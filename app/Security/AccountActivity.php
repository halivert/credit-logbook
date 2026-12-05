<?php

namespace App\Security;

use App\Models\User;

/**
 * A change to the account made in the app (its email, its deletion), for
 * its security activity (see RecordSecurityEvents).
 */
final class AccountActivity
{
    /** @param  string  $type  One of the types of SecurityEvent */
    public function __construct(
        public User $user,
        public string $type,
    ) {}
}
