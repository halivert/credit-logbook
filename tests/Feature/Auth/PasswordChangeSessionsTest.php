<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/**
 * A new password closes every other way into the account.
 */
class PasswordChangeSessionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_changing_the_password_closes_the_other_sessions(): void
    {
        $user = User::factory()->create();
        $otherSession = ['password_hash_web' => Auth::guard('web')->hashPasswordForCookie($user->password)];

        $this->actingAs($user)
            ->put(route('user-password.update'), [
                'current_password' => 'password',
                'password' => 'a-new-password',
                'password_confirmation' => 'a-new-password',
            ])
            ->assertSessionHasNoErrors();

        // The device that changed it stays signed in
        $this->get(route('credit-cards.index'))->assertOk();

        // Another device, with the hash of the old password in its session
        $this->flushSession();
        Auth::forgetGuards();

        $this->withSession($otherSession)
            ->actingAs($user->fresh())
            ->get(route('credit-cards.index'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_changing_the_password_revokes_api_tokens_and_remember_me(): void
    {
        $user = User::factory()->create(['remember_token' => 'old-remember-token']);
        $user->createToken('Phone');

        $this->actingAs($user)
            ->put(route('user-password.update'), [
                'current_password' => 'password',
                'password' => 'a-new-password',
                'password_confirmation' => 'a-new-password',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(0, $user->tokens()->count());
        $this->assertNotSame('old-remember-token', $user->fresh()->remember_token);
    }

    public function test_resetting_the_password_revokes_api_tokens(): void
    {
        $user = User::factory()->create(['remember_token' => 'old-remember-token']);
        $token = $user->createToken('Phone')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/user')->assertOk();

        // Each request starts on the web guard; in a test the app is reused
        Auth::shouldUse('web');
        Auth::forgetGuards();

        $this->post(route('password.update'), [
            'token' => Password::broker()->createToken($user),
            'email' => $user->email,
            'password' => 'a-new-password',
            'password_confirmation' => 'a-new-password',
        ])->assertSessionHasNoErrors();

        Auth::forgetGuards();

        // Refused like any request without a session: the app answers 404
        // (App\Http\Middleware\Authenticate), not 401
        $this->withToken($token)->getJson('/api/v1/user')->assertNotFound();
        $this->assertSame(0, $user->tokens()->count());
        $this->assertNotSame('old-remember-token', $user->fresh()->remember_token);
    }

    public function test_resetting_the_password_closes_open_sessions(): void
    {
        $user = User::factory()->create();
        $openSession = ['password_hash_web' => Auth::guard('web')->hashPasswordForCookie($user->password)];

        $this->post(route('password.update'), [
            'token' => Password::broker()->createToken($user),
            'email' => $user->email,
            'password' => 'a-new-password',
            'password_confirmation' => 'a-new-password',
        ])->assertSessionHasNoErrors();

        $this->flushSession();
        Auth::forgetGuards();

        $this->withSession($openSession)
            ->actingAs($user->fresh())
            ->get(route('credit-cards.index'))
            ->assertRedirect(route('login'));
    }
}
