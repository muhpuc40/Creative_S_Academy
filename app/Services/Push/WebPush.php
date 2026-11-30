<?php

namespace App\Services\Push;

use Illuminate\Support\Facades\Http;
use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * Sends one browser notification (Web Push) with PHP's own OpenSSL - no extra package.
 *
 *   Encryption  RFC 8291 (aes128gcm): a new P-256 key for every message, ECDH with the browser's
 *               key, HKDF, AES-128-GCM. Only that browser can read the message.
 *   Identity    RFC 8292 (VAPID): a JWT signed with our private key, so the push service (Google,
 *               Mozilla, Apple, Microsoft) knows it comes from the server the browser trusted.
 *               Keys: config('services.webpush'), made by `php artisan push:vapid-keys`.
 *
 * Keys are base64url: the public key is the 65-byte point (04 || x || y) the website passes to
 * pushManager.subscribe(), the private key is the 32-byte number d.
 */
class WebPush
{
    /** DER header of a P-256 public key (SubjectPublicKeyInfo); the 65-byte point follows. */
    private const P256_PUBLIC_DER = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    /** Largest message the push services take (4096-byte record, minus the 86-byte header and tag). */
    public const MAX_PAYLOAD = 3000;

    /** The push service keeps an undelivered message this long (browser offline), then drops it. */
    public const TTL_SECONDS = 2 * 86400;

    public function configured(): bool
    {
        return filled(config('services.webpush.public_key')) && filled(config('services.webpush.private_key'));
    }

    public function publicKey(): ?string
    {
        return config('services.webpush.public_key') ?: null;
    }

    /**
     * Sends $payload (JSON) to one browser.
     * @return int the push service's HTTP status: 201 delivered; 404 / 410 the browser unsubscribed;
     *             403 our keys don't match the subscription (keys were changed); 0 = no answer.
     */
    public function send(string $endpoint, string $publicKey, string $authToken, array $payload): int
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($json) > self::MAX_PAYLOAD) {
            throw new RuntimeException('Push message is too long.');
        }

        $body = $this->encrypt($json, self::decode($publicKey), self::decode($authToken));

        try {
            return Http::withHeaders([
                'Authorization' => $this->vapidHeader($endpoint),
                'Content-Encoding' => 'aes128gcm',
                'TTL' => (string) self::TTL_SECONDS,
                'Urgency' => 'normal',
            ])->timeout(10)->withBody($body, 'application/octet-stream')->post($endpoint)->status();
        } catch (\Illuminate\Http\Client\ConnectionException) {
            return 0;
        }
    }

    /**
     * RFC 8291 message body: salt(16) | record size(4) | key length(1) | our public key(65) | AES-GCM text.
     * $browserKey is the browser's 65-byte public key, $authSecret its 16-byte secret.
     */
    public function encrypt(string $plaintext, string $browserKey, string $authSecret): string
    {
        if (strlen($browserKey) !== 65 || $browserKey[0] !== "\x04" || strlen($authSecret) !== 16) {
            throw new RuntimeException('Invalid browser push keys.');
        }

        $local = self::newKey();
        $localPublic = self::publicPoint($local);
        $browser = openssl_pkey_get_public(self::pem(hex2bin(self::P256_PUBLIC_DER).$browserKey, 'PUBLIC KEY'));
        $shared = $browser ? openssl_pkey_derive($browser, $local) : false;
        if ($shared === false) {
            throw new RuntimeException('Invalid browser push key.');
        }

        $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\0".$browserKey.$localPublic, $authSecret);
        $salt = random_bytes(16);
        $key = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);

        $tag = '';
        $cipher = openssl_encrypt($plaintext."\x02", 'aes-128-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);

        return $salt.pack('N', 4096).chr(65).$localPublic.$cipher.$tag;
    }

    /** "vapid t=<JWT>, k=<public key>": the JWT is valid for 12 hours, for this push service only. */
    private function vapidHeader(string $endpoint): string
    {
        $url = parse_url($endpoint);
        $audience = $url['scheme'].'://'.$url['host'].(isset($url['port']) ? ':'.$url['port'] : '');

        $input = self::encode(json_encode(['typ' => 'JWT', 'alg' => 'ES256']))
            .'.'.self::encode(json_encode(['aud' => $audience, 'exp' => time() + 12 * 3600, 'sub' => config('services.webpush.subject')], JSON_UNESCAPED_SLASHES));

        $private = openssl_pkey_get_private($this->privatePem());
        if (!$private || !openssl_sign($input, $signature, $private, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('VAPID_PRIVATE_KEY is not a valid key. Run: php artisan push:vapid-keys');
        }

        return 'vapid t='.$input.'.'.self::encode(self::rawSignature($signature)).', k='.$this->publicKey();
    }

    /** Our private key as PEM (SEC1 ECPrivateKey: version 1, d, curve P-256, public point). */
    private function privatePem(): string
    {
        $d = self::decode((string) config('services.webpush.private_key'));
        $public = self::decode((string) $this->publicKey());
        if (strlen($d) !== 32 || strlen($public) !== 65) {
            throw new RuntimeException('VAPID keys are missing or invalid. Run: php artisan push:vapid-keys');
        }

        $der = hex2bin('30770201010420').$d.hex2bin('a00a06082a8648ce3d030107a144034200').$public;

        return self::pem($der, 'EC PRIVATE KEY');
    }

    /** A new key pair: ['public_key' => ..., 'private_key' => ...] (base64url), for the .env file. */
    public static function generateKeys(): array
    {
        $key = self::newKey();
        $d = openssl_pkey_get_details($key)['ec']['d'];

        return [
            'public_key' => self::encode(self::publicPoint($key)),
            'private_key' => self::encode(str_pad($d, 32, "\0", STR_PAD_LEFT)),
        ];
    }

    private static function newKey(): OpenSSLAsymmetricKey
    {
        $options = ['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC];
        if ($conf = config('services.webpush.openssl_conf')) {
            $options['config'] = $conf;
        }

        $key = openssl_pkey_new($options);
        if ($key === false) {
            throw new RuntimeException('OpenSSL could not make a P-256 key ('.(openssl_error_string() ?: 'no details')
                .'). On Windows set WEBPUSH_OPENSSL_CONF in .env to an openssl.cnf file, e.g. D:/xampp/apache/conf/openssl.cnf (forward slashes)');
        }

        return $key;
    }

    /** 65-byte uncompressed point 04 || x || y. */
    private static function publicPoint(OpenSSLAsymmetricKey $key): string
    {
        $ec = openssl_pkey_get_details($key)['ec'];

        return "\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
    }

    /** OpenSSL signs in DER (SEQUENCE of two INTEGERs); a JWT needs r || s, 32 bytes each. */
    private static function rawSignature(string $der): string
    {
        $pos = 2 + ((ord($der[1]) & 0x80) ? (ord($der[1]) & 0x7f) : 0);
        $raw = '';
        for ($i = 0; $i < 2; $i++) {
            $length = ord($der[$pos + 1]);
            $raw .= str_pad(ltrim(substr($der, $pos + 2, $length), "\0"), 32, "\0", STR_PAD_LEFT);
            $pos += 2 + $length;
        }

        return $raw;
    }

    private static function pem(string $der, string $label): string
    {
        return "-----BEGIN {$label}-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END {$label}-----\n";
    }

    public static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function decode(string $text): string
    {
        return (string) base64_decode(strtr($text, '-_', '+/'), true);
    }
}
