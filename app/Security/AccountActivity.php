<?php

namespace App\Security;

use App\Models\User;

/**
 * A change to the account made in the app (its email, its deletion, its
 * recovery), for its security activity (see RecordSecurityEvents).
 */
final class AccountActivity
{
    /**
     * @param  string  $type  One of the types of SecurityEvent
     * @param  string|null  $alert  Where its alert goes, when it isn't the
     *                              account's email (it just changed)
     */
    public function __construct(
        public User $user,
        public string $type,
        public ?string $detail = null,
        public ?string $alert = null,
    ) {}
}
