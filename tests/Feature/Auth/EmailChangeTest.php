<?php

namespace Tests\Feature\Auth;

use App\EmailChanges\EmailChange;
use App\Models\User;
use App\Notifications\ConfirmNewEmail;
use App\Notifications\ResetPassword;
use App\Notifications\SecurityAlert;
use App\Security\SecurityEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EmailChangeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        config(['privacy.email' => 'privacidad@example.com']);
    }

    private function requestChange(User $user, string $email = 'hola@gmail.com'): void
    {
        $this->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => $user->name,
                'email' => $email,
                'current_password' => 'password',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));
    }

    /** The "not me" link of the latest alert of that kind sent to that address */
    private function notMeUrl(string $to, string $type = SecurityEvent::EMAIL_CHANGE_REQUESTED): string
    {
        $url = null;

        Notification::assertSentOnDemand(
            SecurityAlert::class,
            function (SecurityAlert $alert, array $channels, AnonymousNotifiable $notifiable) use (&$url, $to, $type) {
                if ($alert->type === $type && $notifiable->routes['mail'] === $to) {
                    $url = $alert->recoveryUrl;

                    return true;
                }

                return false;
            },
        );

        return $url;
    }

    public function test_changing_the_email_needs_the_password(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com']);

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), ['name' => $user->name, 'email' => 'otra@example.com'])
            ->assertSessionHasErrors('current_password');

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), [
                'name' => $user->name,
                'email' => 'otra@example.com',
                'current_password' => 'wrong-password',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertNull($user->fresh()->pending_email);
        Notification::assertNothingSent();
    }

    public function test_changing_only_the_name_doesnt_need_the_password(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com']);

        $this->actingAs($user)
            ->patch(route('profile.update'), ['name' => 'Ana María', 'email' => 'Ana@Example.com'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Ana María', $user->fresh()->name);
        $this->assertNull($user->fresh()->pending_email);
        Notification::assertNothingSent();
    }

    public function test_the_new_email_waits_and_the_current_one_keeps_working(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com']);

        $this->requestChange($user);

        $user->refresh();
        $this->assertSame('ana@example.com', $user->email);
        $this->assertSame('hola@gmail.com', $user->pending_email);
        $this->assertNotNull($user->email_verified_at);

        Notification::assertSentOnDemand(
            ConfirmNewEmail::class,
            fn ($notification, $channels, AnonymousNotifiable $notifiable) => $notifiable->routes['mail'] === 'hola@gmail.com',
        );

        // Reset links still go to the current address only
        $this->post(route('password.email'), ['email' => 'hola@gmail.com']);
        Notification::assertNotSentTo($user, ResetPassword::class);

        // And the data stays reachable: the account always has a proven address
        $this->actingAs($user)->get(route('credit-cards.index'))->assertOk();

        $this->assertTrue($user->securityEvents()->where('type', SecurityEvent::EMAIL_CHANGE_REQUESTED)->exists());
    }

    public function test_the_current_address_is_told_with_a_way_back(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com']);

        $this->requestChange($user);

        Notification::assertSentOnDemand(
            SecurityAlert::class,
            function (SecurityAlert $alert, array $channels, AnonymousNotifiable $notifiable) {
                $mail = $alert->toMail($notifiable);
                $text = implode(' ', [...$mail->introLines, ...$mail->outroLines]);

                return $alert->type === SecurityEvent::EMAIL_CHANGE_REQUESTED
                    && $notifiable->routes['mail'] === 'ana@example.com'
                    && str_contains($text, 'h***@gmail.com')
                    && ! str_contains($text, 'hola@gmail.com')
                    && $mail->actionUrl === $alert->recoveryUrl;
            },
        );
    }

    public function test_once_changed_the_previous_address_is_told_too(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com']);
        $this->requestChange($user);

        $this->post(EmailChange::confirmUrl($user->fresh()));

        $this->assertNotEmpty($this->notMeUrl('ana@example.com', SecurityEvent::EMAIL_CHANGED));
    }

    public function test_opening_the_link_asks_and_then_changes_the_email(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com']);
        $this->requestChange($user);
        $link = EmailChange::confirmUrl($user->fresh());

        // A mail scanner opening it changes nothing
        $this->get($link)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/ConfirmNewEmail')
                ->where('email', 'hola@gmail.com'));
        $this->assertSame('ana@example.com', $user->fresh()->email);

        $this->post($link)->assertRedirect(route('profile.edit'));

        $user->refresh();
        $this->assertSame('hola@gmail.com', $user->email);
        $this->assertNull($user->pending_email);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue($user->securityEvents()->where('type', SecurityEvent::EMAIL_CHANGED)->exists());
    }

    public function test_a_link_for_another_or_a_cancelled_change_does_nothing(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com']);
        $this->requestChange($user, 'primero@example.com');
        $firstLink = EmailChange::confirmUrl($user->fresh());

        $this->requestChange($user, 'segundo@example.com');
        $this->get($firstLink);
        $this->assertSame('ana@example.com', $user->fresh()->email);

        $secondLink = EmailChange::confirmUrl($user->fresh());
        $this->actingAs($user)->delete(route('email-change.cancel'))->assertRedirect(route('profile.edit'));
        $this->assertNull($user->fresh()->pending_email);

        $this->get($secondLink);
        $this->assertSame('ana@example.com', $user->fresh()->email);
    }

    public function test_an_address_that_got_an_account_meanwhile_isnt_taken(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com']);
        $this->requestChange($user);
        User::factory()->create(['email' => 'hola@gmail.com']);

        $this->post(EmailChange::confirmUrl($user->fresh()));

        $this->assertSame('ana@example.com', $user->fresh()->email);
    }

    public function test_not_me_asks_first(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com']);
        $this->requestChange($user);
        $password = $user->fresh()->password;

        $this->get($this->notMeUrl('ana@example.com'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/RecoverAccount'));

        // A mail scanner opening the link changes nothing
        $this->assertSame('hola@gmail.com', $user->fresh()->pending_email);
        $this->assertSame($password, $user->fresh()->password);
    }

    public function test_not_me_cancels_the_change_and_closes_every_way_in(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com', 'remember_token' => 'old']);

        // Set up with the password before asking for the change, or after
        $passkey = $this->passkeyFor($user, 'Ajena');
        $user->forceFill([
            'two_factor_secret' => encrypt('SECRET'),
            'two_factor_recovery_codes' => encrypt('["CODE"]'),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $this->requestChange($user);
        $notMe = $this->notMeUrl('ana@example.com');
        $oldSession = ['password_hash_web' => Auth::guard('web')->hashPasswordForCookie($user->fresh()->password)];

        $this->flushSession();
        Auth::forgetGuards();

        $response = $this->post($notMe);

        $user->refresh();
        $response->assertRedirectContains('/nuevo-password/');
        $this->assertSame('ana@example.com', $user->email);
        $this->assertNull($user->pending_email);
        $this->assertNotSame('old', $user->remember_token);
        $this->assertFalse(Hash::check('password', $user->password));
        $this->assertNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_confirmed_at);
        $this->assertModelMissing($passkey);
        $this->assertTrue($user->securityEvents()->where('type', SecurityEvent::ACCOUNT_RECOVERED)->exists());

        // The session of whoever asked for it is closed
        $this->flushSession();
        Auth::forgetGuards();
        $this->withSession($oldSession)
            ->actingAs($user)
            ->get(route('credit-cards.index'))
            ->assertRedirect(route('login'));
    }

    public function test_not_me_undoes_a_confirmed_change(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com']);
        $this->requestChange($user);
        $notMe = $this->notMeUrl('ana@example.com');
        $this->post(EmailChange::confirmUrl($user->fresh()));
        $this->assertSame('hola@gmail.com', $user->fresh()->email);

        $this->flushSession();
        Auth::forgetGuards();

        $this->post($notMe)->assertRedirectContains('/nuevo-password/');

        $this->assertSame('ana@example.com', $user->fresh()->email);
    }

    public function test_after_chained_changes_the_first_address_takes_it_back_for_good(): void
    {
        $user = User::factory()->create(['email' => 'a@example.com']);

        // A → B, confirmed
        $this->requestChange($user, 'b@example.com');
        $linkToA = $this->notMeUrl('a@example.com');
        $this->post(EmailChange::confirmUrl($user->fresh()));

        // B → C, confirmed: this notice reached B, whoever made the changes
        $this->travel(1)->minutes();
        Notification::fake();
        $this->requestChange($user->fresh(), 'c@example.com');
        $linkToB = $this->notMeUrl('b@example.com');
        $this->post(EmailChange::confirmUrl($user->fresh()));
        $this->assertSame('c@example.com', $user->fresh()->email);

        // A's link still works, and goes back to A
        $this->travel(1)->minutes();
        $this->flushSession();
        Auth::forgetGuards();
        $this->post($linkToA)->assertRedirectContains('/nuevo-password/');
        $this->assertSame('a@example.com', $user->fresh()->email);

        // B's can't take it again
        $this->post($linkToB)->assertRedirect(route('login'));
        $this->assertSame('a@example.com', $user->fresh()->email);

        // And A's keeps working
        $this->post($linkToA)->assertRedirectContains('/nuevo-password/');
        $this->assertSame('a@example.com', $user->fresh()->email);
    }

    public function test_a_later_change_has_its_own_way_back(): void
    {
        $user = User::factory()->create(['email' => 'a@example.com']);
        $this->requestChange($user, 'b@example.com');
        $this->flushSession();
        Auth::forgetGuards();
        $this->post($this->notMeUrl('a@example.com'));

        // Months later the owner changes it for real
        $this->travel(2)->months();
        Notification::fake();
        $user->forceFill(['password' => 'password'])->save();
        $this->requestChange($user->fresh(), 'd@example.com');
        $this->post(EmailChange::confirmUrl($user->fresh()));

        $this->flushSession();
        Auth::forgetGuards();
        $this->post($this->notMeUrl('a@example.com'))->assertRedirectContains('/nuevo-password/');
        $this->assertSame('a@example.com', $user->fresh()->email);
    }

    public function test_two_accounts_waiting_for_the_same_address_the_first_to_confirm_gets_it(): void
    {
        $ana = User::factory()->create(['email' => 'ana@example.com']);
        $beto = User::factory()->create(['email' => 'beto@example.com']);
        $this->requestChange($ana, 'compartido@example.com');
        $this->requestChange($beto, 'compartido@example.com');

        $this->post(EmailChange::confirmUrl($beto->fresh()));
        $this->post(EmailChange::confirmUrl($ana->fresh()));

        $this->assertSame('compartido@example.com', $beto->fresh()->email);
        $this->assertSame('ana@example.com', $ana->fresh()->email);
        $this->assertNull($ana->fresh()->pending_email);
    }

    public function test_three_email_changes_an_hour_at_most(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com']);

        foreach (['uno', 'dos', 'tres'] as $name) {
            $this->requestChange($user->fresh(), "{$name}@example.com");
        }

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), [
                'name' => $user->name,
                'email' => 'cuatro@example.com',
                'current_password' => 'password',
            ])
            ->assertSessionHasErrors('email');
        $this->assertSame('tres@example.com', $user->fresh()->pending_email);
        Notification::assertSentOnDemandTimes(ConfirmNewEmail::class, 3);

        // The name isn't limited
        $this->actingAs($user)
            ->patch(route('profile.update'), ['name' => 'Ana María', 'email' => 'ana@example.com'])
            ->assertSessionHasNoErrors();

        $this->travel(61)->minutes();
        $this->requestChange($user->fresh(), 'cuatro@example.com');
    }

    public function test_not_me_needs_the_signed_link(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com']);
        $this->requestChange($user);

        $this->post($this->notMeUrl('ana@example.com').'x')->assertForbidden();

        $this->assertSame('hola@gmail.com', $user->fresh()->pending_email);
    }

    private function passkeyFor(User $user, string $name)
    {
        return $user->passkeys()->forceCreate([
            'name' => $name,
            'credential_id' => bin2hex(random_bytes(16)),
            'credential' => ['publicKey' => 'not-a-real-key'],
        ]);
    }
}
