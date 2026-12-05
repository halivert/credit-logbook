<?php

namespace App\Security;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * The "not me" link of every security alert: the account goes back to the
 * address the alert was sent to, and every way in that whoever did it may
 * have goes. They knew the password, so nothing they could have set up
 * with it is kept.
 */
final class AccountRecovery
{
    /** How long an alert's link can take the account back */
    public const DAYS = 7;

    /**
     * Carries the address it was sent to, to go back to it whatever changed
     * since (encrypted: links end up in logs), and when the alert happened.
     */
    public static function url(User $user, string $email, Carbon $alertAt): string
    {
        return URL::temporarySignedRoute(
            'account-recovery.show',
            now()->addDays(self::DAYS),
            [
                'user' => $user,
                'email' => Crypt::encryptString($email),
                'at' => $alertAt->getTimestamp(),
            ],
        );
    }

    /**
     * The earliest alert wins. After A→B→C, the alert of the second change
     * reaches B, whoever made the changes: once A took the account back,
     * links of alerts after A's and before that can't take it again.
     * Later alerts have their own.
     */
    public static function isValid(User $user, Carbon $alertAt): bool
    {
        return $user->recovered_at === null
            || $alertAt->lte($user->recovered_alert_at)
            || $alertAt->gt($user->recovered_at);
    }

    /** False when the address has another account by now */
    public static function recover(User $user, string $email, Carbon $alertAt): bool
    {
        if ($user->email !== $email
            && User::query()->where('email', $email)->whereKeyNot($user->getKey())->exists()) {
            return false;
        }

        DB::transaction(function () use ($user, $email, $alertAt) {
            $user->forceFill([
                'email' => $email,
                'email_verified_at' => $user->email === $email ? $user->email_verified_at : now(),
                'pending_email' => null,
                // Deleting it may have been next
                'delete_at' => null,
                'recovered_at' => now(),
                'recovered_alert_at' => $alertAt,
                // Nobody knows it: the password they had stops working, and
                // auth.session closes every session (the hash changed)
                'password' => Hash::make(Str::random(64)),
                'remember_token' => Str::random(60),
                // Two factor would lock the owner out, a passkey signs in
                // without the password; the owner sets theirs up again
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
            ])->save();

            $user->passkeys()->delete();
        });

        event(new AccountActivity($user, SecurityEvent::ACCOUNT_RECOVERED));

        return true;
    }
}
