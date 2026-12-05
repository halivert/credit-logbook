<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Notifications\SecurityAlert;
use App\Security\AccountActivity;
use App\Security\SecurityEvent;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Queue;
use Laravel\Fortify\Events\PasswordUpdatedViaController;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Passkeys\Events\PasskeyDeleted;
use Laravel\Passkeys\Events\PasskeyRegistered;
use Tests\TestCase;

class SecurityAlertTest extends TestCase
{
    use RefreshDatabase;

    /** What happens in the app for each alerted type */
    private function triggers(User $user): array
    {
        $passkey = $user->passkeys()->forceCreate([
            'name' => 'iPhone',
            'credential_id' => bin2hex(random_bytes(16)),
            'credential' => ['publicKey' => 'not-a-real-key'],
        ]);

        return [
            SecurityEvent::PASSWORD_CHANGED => new PasswordUpdatedViaController($user),
            SecurityEvent::PASSWORD_RESET => new PasswordReset($user),
            SecurityEvent::PASSKEY_ADDED => new PasskeyRegistered($user, $passkey),
            SecurityEvent::PASSKEY_REMOVED => new PasskeyDeleted($user, $passkey),
            SecurityEvent::TWO_FACTOR_ENABLED => new TwoFactorAuthenticationConfirmed($user),
            SecurityEvent::TWO_FACTOR_DISABLED => new TwoFactorAuthenticationDisabled($user),
            SecurityEvent::RECOVERY_CODES_GENERATED => new RecoveryCodesGenerated($user),
            SecurityEvent::EMAIL_CHANGE_REQUESTED => new AccountActivity($user, SecurityEvent::EMAIL_CHANGE_REQUESTED, detail: 'h***@gmail.com'),
            SecurityEvent::EMAIL_CHANGED => new AccountActivity($user, SecurityEvent::EMAIL_CHANGED, detail: 'h***@gmail.com'),
            SecurityEvent::ACCOUNT_RECOVERED => new AccountActivity($user, SecurityEvent::ACCOUNT_RECOVERED),
        ];
    }

    public function test_every_change_to_how_the_account_signs_in_queues_an_email(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com']);
        $triggers = $this->triggers($user);

        // A new alerted type needs its trigger here, and a description
        $this->assertEqualsCanonicalizing(SecurityEvent::ALERTED, array_keys($triggers));
        $this->assertEqualsCanonicalizing(SecurityEvent::ALERTED, array_keys(SecurityAlert::DESCRIPTIONS));

        foreach ($triggers as $type => $event) {
            Queue::fake();
            // Past the daily limit of alerts
            $this->travel(1)->days();

            event($event);

            Queue::assertPushed(SendQueuedNotifications::class, function (SendQueuedNotifications $job) use ($type) {
                return $job->notification instanceof SecurityAlert
                    && $job->notification->type === $type
                    && $job->notifiables->first()->routes['mail'] === 'ana@example.com';
            });
        }
    }

    public function test_a_few_alerts_a_day_and_the_last_one_says_so(): void
    {
        Queue::fake();
        $user = User::factory()->create();

        foreach (range(1, SecurityAlert::PER_DAY + 2) as $i) {
            event(new RecoveryCodesGenerated($user));
        }

        $alerts = Queue::pushed(SendQueuedNotifications::class)->map->notification;
        $this->assertCount(SecurityAlert::PER_DAY, $alerts);
        $this->assertSame([false, false, false, false, true], $alerts->map->last->all());
        $this->assertStringContainsString('no te mandaremos más avisos', implode(' ', $alerts->last()->toMail(new AnonymousNotifiable)->introLines));

        // Still in the activity
        $this->assertSame(SecurityAlert::PER_DAY + 2, $user->securityEvents()->count());

        $this->travel(1)->days();
        event(new RecoveryCodesGenerated($user));
        $this->assertCount(SecurityAlert::PER_DAY + 1, Queue::pushed(SendQueuedNotifications::class));
    }

    public function test_signing_in_doesnt_alert(): void
    {
        Queue::fake();
        $user = User::factory()->create();

        event(new Login('web', $user, false));

        Queue::assertNothingPushed();
    }

    public function test_the_email_says_what_when_where_from_and_how_to_take_it_back(): void
    {
        Queue::fake();
        config(['privacy.email' => 'privacidad@example.com']);
        $user = User::factory()->create(['email' => 'ana@example.com']);
        $this->travelTo('2026-12-04 18:30:00');

        $this->withHeader('User-Agent', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36')
            ->actingAs($user)
            ->put(route('user-password.update'), [
                'current_password' => 'password',
                'password' => 'a-new-password',
                'password_confirmation' => 'a-new-password',
            ])
            ->assertSessionHasNoErrors();

        Queue::assertPushed(SendQueuedNotifications::class, function (SendQueuedNotifications $job) {
            $alert = $job->notification;
            $mail = $alert->toMail(new AnonymousNotifiable);
            $text = implode(' ', [...$mail->introLines, ...$mail->outroLines]);

            return $alert instanceof SecurityAlert
                && str_contains($text, 'Se cambió la contraseña')
                // 18:30 UTC in Mexico City
                && str_contains($text, '4 de diciembre a las 12:30')
                && str_contains($text, 'Chrome')
                && str_contains($text, 'privacidad@example.com')
                && $mail->actionText === 'No fui yo'
                && $mail->actionUrl === $alert->recoveryUrl;
        });
    }
}
