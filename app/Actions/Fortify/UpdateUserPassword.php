<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;

class UpdateUserPassword implements UpdatesUserPasswords
{
    use PasswordValidationRules;

    /**
     * Validate and update the user's password.
     *
     * @param  array<string, string>  $input
     */
    public function update(User $user, array $input): void
    {
        Validator::make($input, [
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => $this->passwordRules(),
        ], [
            'current_password.current_password' => __('The provided password does not match your current password.'),
        ])->validateWithBag('updatePassword');

        // A new remember token: "remember me" cookies on other devices stop
        // working, even on routes without auth.session.
        $user->forceFill([
            'password' => Hash::make($input['password']),
            'remember_token' => Str::random(60),
        ])->save();

        // Whoever had the old password may have made a token with it
        $user->tokens()->delete();

        // Other sessions are closed by auth.session (the hash changed). This
        // keeps the device making the change signed in: it requeues its
        // remember cookie with the new token, and auth.session on this route
        // stores the new hash in its session.
        if (Auth::guard('web')->user()?->is($user)) {
            Auth::guard('web')->logoutOtherDevices($input['password']);
        }
    }
}
