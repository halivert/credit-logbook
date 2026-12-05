<?php

namespace App\Enums;

/**
 * The plans differ only in how many cards can be written to: every feature
 * is in all of them.
 */
enum Subscription: string
{
    case Free = 'Free';

    case Pro = 'Pro';

    /**
     * Paid once: Pro for the life of the service. The first seats pay the
     * founder price and keep the badge (App\Plans\LifetimeOffer)
     */
    case Lifetime = 'Lifetime';

    /** Invited during the beta: free as promised, whatever the plans become */
    case Founder = 'Founder';

    /** Cards that can be written to; null is unlimited */
    public function cardLimit(): ?int
    {
        return match ($this) {
            self::Free => 2,
            self::Pro, self::Lifetime, self::Founder => null,
        };
    }
}
