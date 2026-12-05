<?php

namespace App\EmailChanges;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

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
}
