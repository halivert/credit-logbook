<?php

namespace App\EmailChanges;

use App\Models\User;
use App\Notifications\ConfirmNewEmail;
use App\Notifications\EmailChangeRequested;
use App\Security\AccountActivity;
use App\Security\SecurityEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Changing the email of an account. The new one waits in pending_email
 * until someone opens the link sent to it; the current one keeps working
 * meanwhile, so the account is never left without a proven address.
 *
 * The current address hears about it with a "not me" link: whoever made
 * the change knew the password and may control the new address, so
 * confirming it proves nothing about who owns the account.
 */
final class EmailChange
{
    public const CONFIRM_HOURS = 24;

    /** How long the "not me" link can take the account back */
    public const NOT_ME_DAYS = 7;

    public static function request(User $user, string $newEmail): void
    {
        $currentEmail = $user->email;

        $user->forceFill(['pending_email' => Str::lower($newEmail)])->save();

        // To addresses, not to the user: the queue sends them later, when
        // the account's email may already be another
        Notification::route('mail', $user->pending_email)
            ->notify(new ConfirmNewEmail(self::confirmUrl($user)));

        Notification::route('mail', $currentEmail)
            ->notify(new EmailChangeRequested($user->pending_email, self::notMeUrl($user, $currentEmail, now())));

        event(new AccountActivity($user, SecurityEvent::EMAIL_CHANGE_REQUESTED));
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

    /**
     * Carries the address it was sent to, to go back to it whatever changed
     * since (encrypted: links end up in logs), and when the change was
     * asked for.
     */
    public static function notMeUrl(User $user, string $previousEmail, Carbon $requestedAt): string
    {
        return URL::temporarySignedRoute(
            'email-change.not-me',
            now()->addDays(self::NOT_ME_DAYS),
            [
                'user' => $user,
                'email' => Crypt::encryptString($previousEmail),
                'requested' => $requestedAt->getTimestamp(),
            ],
        );
    }

    /**
     * The earliest address wins. After A→B→C, B's link reached whoever
     * made the changes: once A took the account back, links of changes
     * asked for after A's and before that can't take it again. Changes
     * asked for later have their own.
     */
    public static function notMeIsValid(User $user, Carbon $requestedAt): bool
    {
        return $user->email_reverted_at === null
            || $requestedAt->lte($user->email_reverted_request_at)
            || $requestedAt->gt($user->email_reverted_at);
    }

    /**
     * A link for another pending email (changed or cancelled since) does
     * nothing. False when there's nothing to confirm or the address got
     * an account in the meantime.
     */
    public static function confirm(User $user, string $hash): bool
    {
        if (! $user->pending_email || ! hash_equals(self::hash($user->pending_email), $hash)) {
            return false;
        }

        if (User::query()->where('email', $user->pending_email)->exists()) {
            self::cancel($user);

            return false;
        }

        $user->forceFill([
            'email' => $user->pending_email,
            'pending_email' => null,
            'email_verified_at' => now(),
        ])->save();

        event(new AccountActivity($user, SecurityEvent::EMAIL_CHANGED));

        return true;
    }

    /**
     * Takes the account back for the previous address: the change is
     * cancelled or undone, and every way in that whoever made it may have
     * goes. False when the previous address has another account by now.
     */
    public static function revert(User $user, string $previousEmail, Carbon $requestedAt): bool
    {
        if ($user->email !== $previousEmail
            && User::query()->where('email', $previousEmail)->whereKeyNot($user->getKey())->exists()) {
            return false;
        }

        DB::transaction(function () use ($user, $previousEmail, $requestedAt) {
            $user->forceFill([
                'email' => $previousEmail,
                'pending_email' => null,
                // Deleting it may have been next
                'delete_at' => null,
                'email_reverted_at' => now(),
                'email_reverted_request_at' => $requestedAt,
                'email_verified_at' => $user->email === $previousEmail ? $user->email_verified_at : now(),
                // Nobody knows it: the password they had stops working, and
                // auth.session closes every session (the hash changed)
                'password' => Hash::make(Str::random(64)),
                'remember_token' => Str::random(60),
                // With the password they could have set up two factor (it'd
                // lock the owner out) or a passkey (it signs in without the
                // password), before asking for the change too. None is kept;
                // the owner sets theirs up again.
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
            ])->save();

            $user->passkeys()->delete();
        });

        event(new AccountActivity($user, SecurityEvent::EMAIL_CHANGE_REVERTED));

        return true;
    }

    private static function hash(string $email): string
    {
        return hash('sha256', $email);
    }
}
