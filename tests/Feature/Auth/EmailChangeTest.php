<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\EmailChanged;
use App\Notifications\VerifyEmail;
use App\Security\SecurityEvent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EmailChangeTest extends TestCase
{
    use RefreshDatabase;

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

        $this->assertSame('ana@example.com', $user->fresh()->email);
    }

    public function test_changing_only_the_name_doesnt_need_the_password(): void
    {
        Notification::fake();

        $user = User::factory()->create(['email' => 'ana@example.com']);

        $this->actingAs($user)
            ->patch(route('profile.update'), ['name' => 'Ana María', 'email' => 'Ana@Example.com'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Ana María', $user->fresh()->name);
        $this->assertNotNull($user->fresh()->email_verified_at);
        Notification::assertNothingSent();
    }

    public function test_the_previous_address_is_told_and_the_new_one_must_be_verified(): void
    {
        Notification::fake();
        config(['privacy.email' => 'privacidad@example.com']);

        $user = User::factory()->create(['email' => 'ana@example.com']);

        $this->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => $user->name,
                'email' => 'hola@gmail.com',
                'current_password' => 'password',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $user->refresh();
        $this->assertSame('hola@gmail.com', $user->email);
        $this->assertNull($user->email_verified_at);

        Notification::assertSentOnDemand(
            EmailChanged::class,
            function (EmailChanged $notification, array $channels, AnonymousNotifiable $notifiable) {
                $text = implode(' ', $notification->toMail($notifiable)->introLines);

                return $notifiable->routes['mail'] === 'ana@example.com'
                    && str_contains($text, 'h***@gmail.com')
                    && ! str_contains($text, 'hola@gmail.com')
                    && str_contains($text, 'privacidad@example.com');
            },
        );
        Notification::assertSentTo($user, VerifyEmail::class);

        $this->assertTrue($user->securityEvents()->where('type', SecurityEvent::EMAIL_CHANGED)->exists());
    }

    public function test_the_notice_goes_through_the_queue(): void
    {
        $this->assertContains(
            ShouldQueue::class,
            class_implements(EmailChanged::class),
        );
    }

    public function test_the_data_needs_a_verified_email(): void
    {
        $user = User::factory()->create(['email_verified_at' => null]);

        $this->actingAs($user)->get(route('credit-cards.index'))->assertRedirect(route('verification.notice'));
        $this->actingAs($user)->get(route('savings.index'))->assertRedirect(route('verification.notice'));
        $this->actingAs($user)->get(route('dispersion.index'))->assertRedirect(route('verification.notice'));

        // The profile stays reachable, to fix a mistyped address
        $this->actingAs($user)->get(route('profile.edit'))->assertOk();
    }

    public function test_existing_accounts_are_marked_verified(): void
    {
        $user = User::factory()->create(['email_verified_at' => null]);

        $migration = require database_path('migrations/2026_12_04_000000_mark_existing_emails_verified.php');
        $migration->up();

        $this->assertNotNull($user->fresh()->email_verified_at);
    }
}
