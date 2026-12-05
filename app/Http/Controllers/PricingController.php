<?php

namespace App\Http\Controllers;

use App\Enums\Subscription;
use App\Plans\LifetimeOffer;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PricingController extends Controller
{
    public function __invoke(Request $request): Response
    {
        abort_unless(config('plans.pricing_page'), 404);

        $seatsLeft = LifetimeOffer::seatsLeft();

        return Inertia::render('Pricing', [
            'freeCardLimit' => Subscription::Free->cardLimit(),
            'pro' => [
                'monthly' => config('plans.prices.pro_monthly'),
                'yearly' => config('plans.prices.pro_yearly'),
            ],
            // While there are founder seats: their price and how many are
            // left; after them, the regular price and no count
            'lifetime' => [
                'price' => LifetimeOffer::price(),
                'founder' => $seatsLeft > 0,
                'seats' => LifetimeOffer::seats(),
                'seatsLeft' => $seatsLeft > 0 ? $seatsLeft : null,
            ],
            'sourceUrl' => config('plans.source_url'),
            'currentPlan' => $request->user()?->plan(),
            'lifetimeFounder' => (bool) $request->user()?->isLifetimeFounder(),
        ]);
    }
}
