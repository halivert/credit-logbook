<?php

/**
 * What the plans cost, shown on /precios. Every plan has every feature: they
 * differ only in how many cards can be written to (App\Enums\Subscription).
 * Nothing charges yet: the page is behind a flag until payments and
 * invoices are sorted out.
 */
return [

    // Off until launch: /precios is a 404 and nothing links to it
    'pricing_page' => (bool) env('PRICING_PAGE', false),

    // Mexican pesos, IVA included (prices to consumers must show the total)
    'prices' => [
        'pro_monthly' => 59,
        'pro_yearly' => 499,
        // Lifetime: the first `lifetime_founder_seats` pay this...
        'lifetime_founder' => 999,
        // ...and whoever comes after, this. Same plan, only the price changes
        'lifetime' => 1499,
    ],

    // Lifetime at the founder price, with the founder badge, for this many
    'lifetime_founder_seats' => 50,

    // Self-hosted: the whole code, AGPL-3.0-or-later
    'source_url' => 'https://github.com/halivert/credit-logbook',

];
