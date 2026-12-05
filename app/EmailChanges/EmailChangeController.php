<?php

namespace App\EmailChanges;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class EmailChangeController extends Controller
{
    private const GONE = 'Este enlace ya no sirve: el cambio se canceló, se pidió otro o ese correo ya tiene una cuenta.';

    /**
     * The link sent to the new address, opened anywhere, signed in or not.
     * It asks first: a mail scanner on a mistyped address that belongs to
     * someone else would confirm it.
     */
    public function show(Request $request, User $user): Response|RedirectResponse
    {
        if (! EmailChange::isPending($user, $request->string('hash')->toString())) {
            return $this->answer($user, self::GONE);
        }

        return Inertia::render('Auth/ConfirmNewEmail', [
            'action' => $request->fullUrl(),
            'email' => $user->pending_email,
        ]);
    }

    public function confirm(Request $request, User $user): RedirectResponse
    {
        $confirmed = EmailChange::confirm($user, $request->string('hash')->toString());

        return $this->answer($user, $confirmed ? "Listo: tu correo ahora es {$user->email}." : self::GONE);
    }

    private function answer(User $user, string $status): RedirectResponse
    {
        return Auth::user()?->is($user)
            ? redirect()->route('profile.edit')->with('status', $status)
            : redirect()->route('login')->with('status', $status);
    }

    public function cancel(Request $request): RedirectResponse
    {
        EmailChange::cancel($request->user());

        return redirect()->route('profile.edit');
    }
}
