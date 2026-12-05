<?php

namespace App\EmailChanges;

use App\Models\User;
use App\Notifications\ConfirmNewEmail;
use App\Security\AccountActivity;
use App\Security\SecurityEvent;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Changing the email of an account. The new one waits in pending_email
 * until someone opens the link sent to it; the current one keeps working
 * meanwhile, so the account is never left without a proven address.
 *
 * The current address gets a security alert with a "not me" link
 * (App\Security\AccountRecovery): whoever made the change knew the
 * password and may control the new address, so confirming it proves
 * nothing about who owns the account.
 */
final class EmailChange
{
    public const CONFIRM_HOURS = 24;

    /** Change requests per account and hour */
    public const PER_HOUR = 3;

    public static function request(User $user, string $newEmail): void
    {
        $user->forceFill(['pending_email' => Str::lower($newEmail)])->save();

        // To the address, not to the user: the queue sends it later
        Notification::route('mail', $user->pending_email)
            ->notify(new ConfirmNewEmail(self::confirmUrl($user)));

        event(new AccountActivity($user, SecurityEvent::EMAIL_CHANGE_REQUESTED, detail: self::mask($user->pending_email)));
    }

    public static function cancel(User $user): void
    {
        $user->forceFill(['pending_email' => null])->save();
    }

    public static function confirmUrl(User $user): string
    {
        return URL::temporarySignedRoute(
            'email-change.confirm',
            now()->addHours(self::CONFIRM_HOURS),
            ['user' => $user, 'hash' => self::hash($user->pending_email)],
        );
    }

    /** A link for another pending email (changed or cancelled since) isn't */
    public static function isPending(User $user, string $hash): bool
    {
        return $user->pending_email && hash_equals(self::hash($user->pending_email), $hash);
    }

    /**
     * False when there's nothing to confirm or the address got an account
     * in the meantime.
     */
    public static function confirm(User $user, string $hash): bool
    {
        if (! self::isPending($user, $hash)) {
            return false;
        }

        if (User::query()->where('email', $user->pending_email)->exists()) {
            self::cancel($user);

            return false;
        }

        $previousEmail = $user->email;

        $user->forceFill([
            'email' => $user->pending_email,
            'pending_email' => null,
            'email_verified_at' => now(),
        ])->save();

        // The alert goes to the previous address, the one that may be losing
        // the account
        event(new AccountActivity($user, SecurityEvent::EMAIL_CHANGED, detail: self::mask($user->email), alert: $previousEmail));

        return true;
    }

    /** h***@gmail.com: enough to recognize it without handing it out */
    public static function mask(string $email): string
    {
        return Str::substr(Str::before($email, '@'), 0, 1).'***@'.Str::after($email, '@');
    }

    private static function hash(string $email): string
    {
        return hash('sha256', $email);
    }
}
