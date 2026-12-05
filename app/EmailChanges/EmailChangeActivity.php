<?php

namespace App\EmailChanges;

use App\Models\User;

/**
 * A step of an email change, for the account's security activity (see
 * App\Security\RecordSecurityEvents).
 */
final class EmailChangeActivity
{
    /** @param  string  $type  One of the EMAIL_CHANGE* types of SecurityEvent */
    public function __construct(
        public User $user,
        public string $type,
    ) {}
}
