<?php

namespace Tests\Feature\Auth;

use App\AccountDeletions\AccountDeletion;
use App\EmailChanges\EmailChange;
use App\Models\User;
use App\Notifications\AccountDeletionRequested;
use App\Notifications\SecurityAlert;
use App\Security\SecurityEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    private function askToDelete(User $user): void
    {
        $this->actingAs($user)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertSessionHasNoErrors();
    }

    public function test_the_account_is_deleted_a_week_later_and_its_owner_is_told(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com']);

        $this->askToDelete($user);

        $this->assertTrue($user->fresh()->delete_at->between(now()->addDays(7)->subMinute(), now()->addDays(7)));
        $this->assertTrue($user->securityEvents()->where('type', SecurityEvent::ACCOUNT_DELETION_REQUESTED)->exists());

        Notification::assertSentOnDemand(
            AccountDeletionRequested::class,
            function (AccountDeletionRequested $notification, array $channels, AnonymousNotifiable $notifiable) {
                $mail = $notification->toMail($notifiable);

                return $notifiable->routes['mail'] === 'ana@example.com'
                    && $mail->actionUrl === $notification->recoveryUrl
                    && str_contains(implode(' ', $mail->outroLines), $notification->cancelUrl);
            },
        );

        // Nothing happens before its time
        $this->travel(6)->days();
        $this->artisan('accounts:delete')->assertSuccessful();
        $this->assertModelExists($user);

        $this->travel(1)->days();
        $this->artisan('accounts:delete')->assertSuccessful();
        $this->assertModelMissing($user);
    }

    public function test_the_owner_can_cancel_it_from_the_profile(): void
    {
        $user = User::factory()->create();
        $this->askToDelete($user);

        $this->actingAs($user)
            ->delete(route('account-deletion.destroy'))
            ->assertRedirect(route('profile.edit'));

        $this->assertNull($user->fresh()->delete_at);
        $this->assertTrue($user->securityEvents()->where('type', SecurityEvent::ACCOUNT_DELETION_CANCELLED)->exists());

        $this->travel(8)->days();
        $this->artisan('accounts:delete');
        $this->assertModelExists($user);
    }

    public function test_the_link_in_the_email_asks_and_then_cancels(): void
    {
        $user = User::factory()->create();
        $this->askToDelete($user);
        $link = AccountDeletion::cancelUrl($user->fresh());

        $this->flushSession();
        Auth::forgetGuards();

        // A mail scanner opening it changes nothing
        $this->get($link)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/CancelAccountDeletion'));
        $this->assertNotNull($user->fresh()->delete_at);

        $this->post($link)->assertRedirect(route('login'));
        $this->assertNull($user->fresh()->delete_at);

        $this->post($link.'x')->assertForbidden();
    }

    public function test_not_me_in_the_email_cancels_it_and_takes_the_account_back(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com']);
        $this->askToDelete($user);

        $recovery = null;
        Notification::assertSentOnDemand(AccountDeletionRequested::class, function ($notification) use (&$recovery) {
            $recovery = $notification->recoveryUrl;

            return true;
        });

        $this->flushSession();
        Auth::forgetGuards();
        $this->post($recovery)->assertRedirectContains('/nuevo-password/');

        $this->assertNull($user->fresh()->delete_at);
        $this->assertFalse(Hash::check('password', $user->fresh()->password));
    }

    public function test_not_me_after_an_email_change_cancels_the_deletion_too(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com']);

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => 'otro@example.com',
            'current_password' => 'password',
        ]);
        $this->post(EmailChange::confirmUrl($user->fresh()));

        // The deletion notice now goes to the new address, not the owner's
        $this->askToDelete($user->fresh());

        $notMe = null;
        Notification::assertSentOnDemand(SecurityAlert::class, function (SecurityAlert $alert, $channels, $notifiable) use (&$notMe) {
            if ($alert->type === SecurityEvent::EMAIL_CHANGE_REQUESTED && $notifiable->routes['mail'] === 'ana@example.com') {
                $notMe = $alert->recoveryUrl;
            }

            return true;
        });

        $this->flushSession();
        Auth::forgetGuards();
        $this->post($notMe);

        $this->assertNull($user->fresh()->delete_at);
        $this->assertSame('ana@example.com', $user->fresh()->email);
    }
}
