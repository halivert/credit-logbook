<?php

namespace App\Plans;

use App\Enums\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Lifetime is one plan with two prices: the founder price for the first
 * seats (config plans.lifetime_founder_seats), the regular one after them.
 * Seats are counted from the sales, which outlive deleted accounts: a seat
 * sold stays sold, so the price never goes back down.
 */
class LifetimeOffer
{
    public static function seats(): int
    {
        return config('plans.lifetime_founder_seats');
    }

    public static function seatsTaken(): int
    {
        return LifetimeSale::query()->where('founder_price', true)->count();
    }

    public static function seatsLeft(): int
    {
        return max(0, static::seats() - static::seatsTaken());
    }

    /** What Lifetime costs now, in pesos */
    public static function price(): int
    {
        return static::seatsLeft() > 0
            ? config('plans.prices.lifetime_founder')
            : config('plans.prices.lifetime');
    }

    /**
     * Records the sale and moves the account to Lifetime, at the founder
     * price while there are seats. For when payments exist; returns whether
     * it was a founder seat.
     */
    public static function grant(User $user): bool
    {
        return DB::transaction(function () use ($user) {
            if ($sale = $user->lifetimeSale()->first()) {
                $user->forceFill(['subscription' => Subscription::Lifetime])->save();

                return $sale->founder_price;
            }

            // Locked so two buyers can't both get the last seat
            $taken = LifetimeSale::query()->where('founder_price', true)->lockForUpdate()->count();
            $founder = $taken < static::seats();

            $user->lifetimeSale()->create(['founder_price' => $founder]);
            $user->forceFill(['subscription' => Subscription::Lifetime])->save();

            return $founder;
        });
    }
}
