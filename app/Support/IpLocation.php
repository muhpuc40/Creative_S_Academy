<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Where an IP address is, from ipwho.is (free, no key). Answers are cached for a day.
 * lookup() tries again on every call after a failure (the admin's location modal);
 * cityCountry() waits 10 minutes, so a page that asks on every visit never stalls on a dead service.
 * Local and private addresses (localhost, 192.168.x.x) have no location.
 */
final class IpLocation
{
    public static function isPublic(?string $ip): bool
    {
        return $ip !== null && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    /**
     * ipwho.is's full answer for a public IP, or null (not public, service down, IP not found).
     *
     * @return array<string, mixed>|null
     */
    public static function lookup(?string $ip, int $timeout = 8): ?array
    {
        if (!self::isPublic($ip)) {
            return null;
        }

        $key = 'ip-location:' . $ip;
        if ($cached = Cache::get($key)) {
            return $cached;
        }

        try {
            $response = Http::timeout($timeout)->acceptJson()->get('https://ipwho.is/' . $ip);
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        $json = $response->json();
        if (!$response->successful() || !is_array($json) || !($json['success'] ?? false)) {
            return null;
        }

        Cache::put($key, $json, now()->addDay());

        return $json;
    }

    /** "Dhaka, Bangladesh" (or just the country), null when unknown. */
    public static function cityCountry(?string $ip, int $timeout = 2): ?string
    {
        if (!self::isPublic($ip) || Cache::has('ip-location-failed:' . $ip)) {
            return null;
        }

        $geo = self::lookup($ip, $timeout);
        if (!$geo) {
            Cache::put('ip-location-failed:' . $ip, true, now()->addMinutes(10));

            return null;
        }

        $parts = array_filter([$geo['city'] ?? null, $geo['country'] ?? null], fn ($part) => is_string($part) && $part !== '');

        return $parts ? implode(', ', array_unique($parts)) : null;
    }
}
