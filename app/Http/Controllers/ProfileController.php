<?php

namespace App\Http\Controllers;

use App\AccountDeletions\AccountDeletion;
use App\EmailChanges\EmailChange;
use App\Http\Requests\ProfileUpdateRequest;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('Profile/Edit', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'pendingEmail' => $request->user()->pending_email,
            'contactEmail' => config('privacy.email'),
            'deleteAt' => $request->user()->delete_at?->toIso8601String(),
            // Lifetime and Founder are lost with the account: said before deleting
            'plan' => $request->user()->plan(),
            'status' => session('status'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();

        // Each request emails any address: with the password, someone could
        // use up the daily sending quota and the security alerts with it
        $key = "email-change:{$user->id}";

        if ($request->changesEmail() && RateLimiter::tooManyAttempts($key, EmailChange::PER_HOUR)) {
            throw ValidationException::withMessages([
                'email' => 'Ya pediste varios cambios de correo. Inténtalo en una hora.',
            ]);
        }

        $user->fill($request->safe()->only(['name']))->save();

        // Not saved yet: it waits until the new address is confirmed
        if ($request->changesEmail()) {
            RateLimiter::hit($key, 3600);
            EmailChange::request($user, $request->validated('email'));
        }

        return Redirect::route('profile.edit');
    }

    /**
     * Ask to delete the account: it happens a week later (AccountDeletion).
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        AccountDeletion::request($request->user());

        return Redirect::route('profile.edit');
    }
}
