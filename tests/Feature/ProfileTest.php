<?php

namespace Tests\Feature;

use App\CreditCards\CreditCard;
use App\Enums\Subscription;
use App\Payments\Payment;
use App\Purchases\Purchase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_profile_knows_the_plan_lost_by_deleting_the_account(): void
    {
        $this->actingAs(User::factory()->subscribed(Subscription::Lifetime)->create())
            ->get(route('profile.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('plan', 'Lifetime'));
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => 'test@example.com',
                'current_password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        // The email waits for its confirmation (see EmailChangeTest)
        $this->assertSame('test@example.com', $user->pending_email);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_ask_to_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete(route('profile.destroy'), [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        // It happens a week later (see AccountDeletionTest)
        $this->assertNotNull($user->fresh()->delete_at);
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from(route('profile.edit'))
            ->delete(route('profile.destroy'), [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrors('password')
            ->assertRedirect(route('profile.edit'));

        $this->assertNull($user->fresh()->delete_at);
    }

    public function test_deleting_the_account_deletes_its_financial_data(): void
    {
        $user = User::factory()->create();
        $creditCard = CreditCard::factory()->for($user)->create();
        $deletedCard = CreditCard::factory()->for($user)->create();
        $deletedCard->delete();
        Purchase::factory()->for($creditCard)->create();
        Payment::factory()->for($creditCard)->create();

        $this->actingAs($user)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertSessionHasNoErrors();

        $this->travel(7)->days();
        $this->artisan('accounts:delete')->assertSuccessful();

        $this->assertModelMissing($user);
        $this->assertDatabaseCount('credit_cards', 0);
        $this->assertDatabaseCount('purchases', 0);
        $this->assertDatabaseCount('payments', 0);
    }
}
