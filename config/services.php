<?php

return [

    // Browser notifications (Web Push, App\Services\Push\WebPush). Make the keys once with
    // `php artisan push:vapid-keys`; changing them later stops every browser that turned
    // notifications on until the website registers it again (it does so by itself).
    'webpush' => [
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        // who sends the notifications, for the push services: an https:// address or mailto:
        'subject' => env('VAPID_SUBJECT', 'https://creative-s-academy.com'),
        // Windows only, if OpenSSL can't make keys: path to an openssl.cnf (XAMPP: D:/xampp/apache/conf/openssl.cnf - forward slashes in .env)
        'openssl_conf' => env('WEBPUSH_OPENSSL_CONF'),
    ],

];
