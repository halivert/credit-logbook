<?php

namespace App\EmailChanges;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Password;
use Inertia\Inertia;
use Inertia\Response;

class EmailChangeController extends Controller
{
    /**
     * The link sent to the new address. Opened anywhere, signed in or not.
     */
    public function confirm(Request $request, User $user): RedirectResponse
    {
        $confirmed = EmailChange::confirm($user, $request->string('hash')->toString());

        $status = $confirmed
            ? "Listo: tu correo ahora es {$user->email}."
            : 'Este enlace ya no sirve: el cambio se canceló, se pidió otro o ese correo ya tiene una cuenta.';

        return Auth::user()?->is($user)
            ? redirect()->route('profile.edit')->with('status', $status)
            : redirect()->route('login')->with('status', $status);
    }

    public function cancel(Request $request): RedirectResponse
    {
        EmailChange::cancel($request->user());

        return redirect()->route('profile.edit');
    }

    /**
     * The "not me" link asks before acting: mail scanners open links, and
     * this one closes sessions and resets the password.
     */
    public function showNotMe(Request $request, User $user): Response
    {
        $this->previousEmail($request);

        return Inertia::render('Auth/EmailChangeNotMe', [
            'action' => $request->fullUrl(),
        ]);
    }

    public function notMe(Request $request, User $user): RedirectResponse
    {
        $previousEmail = $this->previousEmail($request);

        // Reset links someone may have asked for with the new address
        Password::broker(config('fortify.passwords'))->deleteToken($user);

        if (! EmailChange::revert($user, $previousEmail, Carbon::createFromTimestamp($request->integer('since')))) {
            return redirect()->route('login')->with('status', 'No pudimos recuperar la cuenta desde este enlace: '
                .'ese correo ya tiene otra cuenta.'.(config('privacy.email') ? ' Escríbenos a '.config('privacy.email').'.' : ''));
        }

        if (Auth::check()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        // Straight to choosing a new password, like an invitation
        return redirect()->route('password.reset', [
            'token' => Password::broker(config('fortify.passwords'))->createToken($user),
            'email' => $user->email,
        ]);
    }

    private function previousEmail(Request $request): string
    {
        try {
            return Crypt::decryptString($request->string('email')->toString());
        } catch (DecryptException) {
            abort(403);
        }
    }
}
