<?php

return [

    'issuer' => env('CERTIFICATE_ISSUER', 'Creative S Academy'),

    'logo' => public_path('creative-s.svg'),        // at the top
    'watermark' => public_path('watermark.png'),         // faint, in the middle
    'seal' => storage_path('app/private/invoice/seal.png'),   // the same seal as the invoices
];
