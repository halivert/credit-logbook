<?php

namespace App\API;

use App\Http\Controllers\Controller;
use App\Security\EnsureIpIsNotBlocked;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Requests\LoginRequest;
use Laravel\Sanctum\PersonalAccessToken;

class LoginController extends Controller
{
    public function store(LoginRequest $request): string
    {
        $attrs = $request->validated();

        // The same limit per IP as the web sign in
        app(EnsureIpIsNotBlocked::class)->handle($request, fn () => null);

        $email = Str::lower($attrs[Fortify::username()]);

        // Through the user provider: a missing account takes as long as a
        // wrong password (App\Auth\TimingSafeUserProvider)
        $credentials = [Fortify::username() => $email, 'password' => $request->password];
        $user = Auth::guard('web')->getProvider()->retrieveByCredentials($credentials);

        if (!$user || !Auth::guard('web')->getProvider()->validateCredentials($user, $credentials)) {
            // Counted like a web attempt: activity, metrics and the IP limit
            event(new Failed('sanctum', $user, [Fortify::username() => $email]));

            throw ValidationException::withMessages([
                Fortify::username() => [__('auth.failed')],
            ]);
        }

        // Tokens can't go through the two factor challenge yet, so they
        // must not become a way around it.
        if ($user->two_factor_confirmed_at) {
            throw ValidationException::withMessages([
                Fortify::username() => [__('auth.failed')],
            ]);
        }

        return $user->createToken(
            $attrs['device_name'] ?? 'Web'
        )->plainTextToken;
    }

    public function destroy(Request $request): JsonResponse
    {
        // The token Sanctum checked, not one read from the header. Signed in
        // with the session cookie there's no token to delete.
        $token = $request->user()->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->json(null, 204);
    }
}
