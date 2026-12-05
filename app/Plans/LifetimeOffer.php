<?php

namespace App\Plans;

use App\Enums\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Lifetime is one plan with two prices: the founder price for the first
 * seats (config plans.lifetime_founder_seats), the regular one after them.
 * Seats are counted from every sale at the founder price, refunded or of a
 * deleted account included: a seat sold stays sold, so the price never goes
 * back down.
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
                // Already theirs: no second sale
                $user->forceFill(['subscription' => Subscription::Lifetime])->save();

                return $sale->founder_price;
            }

            // Locked so two buyers can't both get the last seat
            $taken = LifetimeSale::query()->where('founder_price', true)->lockForUpdate()->count();
            $founder = $taken < static::seats();

            $user->lifetimeSales()->create(['founder_price' => $founder]);
            $user->forceFill(['subscription' => Subscription::Lifetime])->save();

            return $founder;
        });
    }

    /**
     * A refund or chargeback: the account goes back to free (cards over the
     * limit become read-only) but the seat isn't freed.
     */
    public static function refund(User $user): void
    {
        DB::transaction(function () use ($user) {
            $user->lifetimeSale()->first()?->forceFill(['refunded_at' => now()])->save();

            if ($user->plan() === Subscription::Lifetime) {
                $user->forceFill(['subscription' => Subscription::Free])->save();
            }
        });
    }
}
