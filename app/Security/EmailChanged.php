<?php

namespace App\Security;

use App\Models\User;

/**
 * The account's email changed, from the profile page.
 */
final class EmailChanged
{
    public function __construct(
        public User $user,
        public string $previousEmail,
    ) {}
}
