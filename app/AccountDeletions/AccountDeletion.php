<?php

namespace App\AccountDeletions;

use App\Security\AccountActivity;
use App\Security\AccountRecovery;
use App\Models\User;
use App\Notifications\AccountDeletionRequested;
use App\Security\SecurityEvent;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

/**
 * Deleting an account takes effect a week later. Cards are deleted for
 * good, so whoever got the password mustn't be able to wipe everything at
 * once: the owner hears about it and can cancel meanwhile.
 */
final class AccountDeletion
{
    public const DAYS = 7;

    public static function request(User $user): void
    {
        $user->forceFill(['delete_at' => now()->addDays(self::DAYS)])->save();

        // To the address, not the user: the queue may send it after a change
        Notification::route('mail', $user->email)
            ->notify(new AccountDeletionRequested(
                $user->delete_at,
                self::cancelUrl($user),
                AccountRecovery::url($user, $user->email, now()),
            ));

        event(new AccountActivity($user, SecurityEvent::ACCOUNT_DELETION_REQUESTED));
    }

    public static function cancel(User $user): void
    {
        if ($user->delete_at === null) {
            return;
        }

        $user->forceFill(['delete_at' => null])->save();

        event(new AccountActivity($user, SecurityEvent::ACCOUNT_DELETION_CANCELLED));
    }

    /** Works until the deletion happens */
    public static function cancelUrl(User $user): string
    {
        return URL::temporarySignedRoute('account-deletion.cancel', $user->delete_at, ['user' => $user]);
    }
}
