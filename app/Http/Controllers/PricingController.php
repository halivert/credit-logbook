<?php

namespace App\Http\Controllers;

use App\Enums\Subscription;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PricingController extends Controller
{
    public function __invoke(Request $request): Response
    {
        abort_unless(config('plans.pricing_page'), 404);

        $sold = User::query()->where('subscription', Subscription::Lifetime)->count();

        return Inertia::render('Pricing', [
            'freeCardLimit' => Subscription::Free->cardLimit(),
            'prices' => config('plans.prices'),
            'lifetimeSeatsLeft' => max(0, config('plans.lifetime_seats') - $sold),
            'currentPlan' => $request->user()?->plan(),
        ]);
    }
}
