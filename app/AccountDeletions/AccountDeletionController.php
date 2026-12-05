<?php

namespace App\AccountDeletions;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class AccountDeletionController extends Controller
{
    /** From the profile */
    public function destroy(Request $request): RedirectResponse
    {
        AccountDeletion::cancel($request->user());

        return redirect()->route('profile.edit');
    }

    /**
     * The link in the email asks before acting: a mail scanner opening it
     * would cancel every deletion.
     */
    public function show(Request $request, User $user): Response
    {
        return Inertia::render('Auth/CancelAccountDeletion', [
            'action' => $request->fullUrl(),
            'deleteAt' => $user->delete_at?->toIso8601String(),
        ]);
    }

    public function cancel(Request $request, User $user): RedirectResponse
    {
        AccountDeletion::cancel($user);

        $status = 'Listo: tu cuenta ya no se borrará.';

        return Auth::user()?->is($user)
            ? redirect()->route('profile.edit')->with('status', $status)
            : redirect()->route('login')->with('status', $status);
    }
}
