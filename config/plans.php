<?php

/**
 * What the plans cost, shown on /precios. Nothing charges yet: the page is
 * behind a flag until payments and invoices are sorted out.
 */
return [

    // Off until launch: /precios is a 404 and nothing links to it
    'pricing_page' => (bool) env('PRICING_PAGE', false),

    // Mexican pesos, IVA included (prices to consumers must show the total)
    'prices' => [
        'pro_monthly' => 49,
        'pro_yearly' => 490,
        'lifetime' => 1290,
    ],

    // Lifetime is a launch offer: only this many are sold
    'lifetime_seats' => 100,

];
