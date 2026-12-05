<?php

namespace App\Plans;

use App\Enums\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Lifetime is one plan with two prices: the founder price for the first
 * seats (config plans.lifetime_founder_seats), the regular one after them.
 */
class LifetimeOffer
{
    public static function seats(): int
    {
        return config('plans.lifetime_founder_seats');
    }

    /** Founder seats taken: Lifetime accounts that bought at that price */
    public static function seatsTaken(): int
    {
        return User::query()
            ->where('subscription', Subscription::Lifetime)
            ->where('lifetime_founder', true)
            ->count();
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
     * Moves the account to Lifetime, at the founder price while there are
     * seats. For when payments exist; returns whether it was a founder seat.
     */
    public static function grant(User $user): bool
    {
        if ($user->plan() === Subscription::Lifetime) {
            return $user->lifetime_founder;
        }

        return DB::transaction(function () use ($user) {
            $taken = User::query()
                ->where('subscription', Subscription::Lifetime)
                ->where('lifetime_founder', true)
                ->lockForUpdate()
                ->count();

            $founder = $taken < static::seats();

            $user->forceFill([
                'subscription' => Subscription::Lifetime,
                'lifetime_founder' => $founder,
            ])->save();

            return $founder;
        });
    }
}
