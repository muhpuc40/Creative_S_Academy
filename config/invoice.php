<?php

return [

    'domain' => env('INVOICE_DOMAIN'),

    'issuer' => [
        'name' => env('INVOICE_NAME', 'Creative S Academy'),
        'phones' => array_map('trim', explode(',', env('INVOICE_PHONES', '+8801796336330,09649336330'))),
        'email' => env('INVOICE_EMAIL', 'support@creative-s-academy.com'),
        'website' => env('INVOICE_WEBSITE', 'creative-s-academy.com'),
    ],


    'logo' => public_path('creative-s.svg'),
    'seal' => storage_path('app/private/invoice/seal.png'),
    'signature' => storage_path('app/private/invoice/signature.png'),
];
