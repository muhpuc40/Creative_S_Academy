<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Browser notifications (Web Push, App\Services\Push\WebPush). Make the keys once with
    // `php artisan push:vapid-keys`; changing them later stops every browser that turned
    // notifications on until the website registers it again (it does so by itself).
    'webpush' => [
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        // who sends the notifications, for the push services: an https:// address or mailto:
        'subject' => env('VAPID_SUBJECT', 'https://creativesacademy.com'),
        // Windows only, if OpenSSL can't make keys: path to an openssl.cnf (XAMPP: D:/xampp/apache/conf/openssl.cnf - forward slashes in .env)
        'openssl_conf' => env('WEBPUSH_OPENSSL_CONF'),
    ],

];
