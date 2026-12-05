<?php

namespace App\Security;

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

class AccountRecoveryController extends Controller
{
    /**
     * Asks before acting: mail scanners open links, and this one closes
     * sessions and resets the password.
     */
    public function show(Request $request, User $user): Response|RedirectResponse
    {
        $this->email($request);

        if (! AccountRecovery::isValid($user, $this->alertAt($request))) {
            return $this->refused();
        }

        return Inertia::render('Auth/RecoverAccount', [
            'action' => $request->fullUrl(),
        ]);
    }

    public function store(Request $request, User $user): RedirectResponse
    {
        $email = $this->email($request);
        $alertAt = $this->alertAt($request);

        if (! AccountRecovery::isValid($user, $alertAt)) {
            return $this->refused();
        }

        // Reset links someone may have asked for with another address
        Password::broker(config('fortify.passwords'))->deleteToken($user);

        if (! AccountRecovery::recover($user, $email, $alertAt)) {
            return redirect()->route('login')->with('status', 'No pudimos recuperar la cuenta desde este enlace: '
                .'ese correo ya tiene otra cuenta.'.$this->contact());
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

    private function refused(): RedirectResponse
    {
        return redirect()->route('login')->with('status', 'Este enlace ya no sirve: la cuenta se recuperó desde un aviso anterior.'.$this->contact());
    }

    private function contact(): string
    {
        return config('privacy.email') ? ' Si necesitas ayuda, escríbenos a '.config('privacy.email').'.' : '';
    }

    private function alertAt(Request $request): Carbon
    {
        return Carbon::createFromTimestamp($request->integer('at'));
    }

    private function email(Request $request): string
    {
        try {
            return Crypt::decryptString($request->string('email')->toString());
        } catch (DecryptException) {
            abort(403);
        }
    }
}
