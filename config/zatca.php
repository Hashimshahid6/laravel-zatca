<?php

return [
    // Your business name exactly as registered with ZATCA (Arabic is supported).
    'seller_name' => env('ZATCA_SELLER_NAME', ''),

    // 15-digit VAT registration number, starts and ends with 3.
    'vat_number' => env('ZATCA_VAT_NUMBER', ''),
];
