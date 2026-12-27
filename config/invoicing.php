<?php

return [

    /*
    | Vendeur indiqué sur les factures. Chaque facture garde une copie de ces
    | informations : les modifier ne change pas les factures déjà émises.
    */
    'seller' => [
        'name' => env('INVOICE_SELLER_NAME', env('APP_NAME', 'WorkNest')),
        'legal' => env('INVOICE_SELLER_LEGAL'), // forme juridique et capital
        'address' => env('INVOICE_SELLER_ADDRESS'),
        'siret' => env('INVOICE_SELLER_SIRET'),
        'vat_number' => env('INVOICE_SELLER_VAT_NUMBER'),
        'email' => env('INVOICE_SELLER_EMAIL'),
    ],

    // Taux de TVA inclus dans les prix, en %. 0 : franchise en base (article 293 B du CGI).
    'vat_rate' => (float) env('INVOICE_VAT_RATE', 20),

];
