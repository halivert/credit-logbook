<?php

namespace Tests\Feature\CreditCards;

use App\CreditCards\CreditCard;
use App\Enums\Subscription;
use App\Models\User;
use App\Purchases\Purchase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The free plan writes to 2 cards; Pro, Lifetime and Founder to any number. Cards over
 * the limit (after going back to free) are read-only, never lost.
 */
class PlanLimitTest extends TestCase
{
    use RefreshDatabase;

    private function cardPayload(): array
    {
        return [
            'name' => 'Oro',
            'due_date' => 5,
            'closing_date' => 20,
            'interest_rate' => '45.50',
            'limit' => '25000.00',
            'timezone' => 'America/Mexico_City',
        ];
    }

    /** Three cards, created a day apart: the oldest come first */
    private function threeCards(User $user): array
    {
        return collect(range(3, 1))
            ->map(fn (int $daysAgo) => CreditCard::factory()->for($user)->create(['created_at' => now()->subDays($daysAgo)]))
            ->all();
    }

    #[Test]
    public function the_free_plan_adds_up_to_two_cards(): void
    {
        $user = User::factory()->create();
        CreditCard::factory()->for($user)->count(2)->create();

        $this->actingAs($user)->get(route('credit-cards.create'))->assertForbidden();
        $this->actingAs($user)->post(route('credit-cards.store'), $this->cardPayload())->assertForbidden();

        $this->assertSame(2, $user->creditCards()->count());

        $this->actingAs($user)->get(route('credit-cards.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('cardLimit', 2)
                ->where('canAddCreditCard', false));
    }

    #[Test]
    public function paid_plans_and_founders_add_any_number_of_cards(): void
    {
        foreach ([Subscription::Pro, Subscription::Lifetime, Subscription::Founder] as $subscription) {
            $user = User::factory()->subscribed($subscription)->create();
            CreditCard::factory()->for($user)->count(5)->create();

            $this->actingAs($user)->post(route('credit-cards.store'), $this->cardPayload())->assertRedirect();

            $this->assertSame(6, $user->creditCards()->count());

            // And every one of them can be edited
            $newest = $user->creditCards()->latest('id')->first();
            $this->assertNull($user->writableCreditCardIds());
            $this->put(route('credit-cards.update', $newest), ['name' => 'Otra'])
                ->assertSessionHasNoErrors()
                ->assertRedirect();
        }
    }

    #[Test]
    public function an_account_from_before_the_plans_is_free(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['subscription' => null])->save();
        CreditCard::factory()->for($user)->count(2)->create();

        $this->actingAs($user->fresh())->post(route('credit-cards.store'), $this->cardPayload())->assertForbidden();
    }

    #[Test]
    public function back_on_free_the_newest_cards_over_the_limit_are_read_only(): void
    {
        $user = User::factory()->subscribed()->create();
        [$oldest, $second, $newest] = $this->threeCards($user);
        $purchase = Purchase::factory()->for($newest)->create();

        $user->forceFill(['subscription' => Subscription::Free])->save();
        $this->actingAs($user->fresh());

        $this->assertFalse($oldest->fresh()->isReadOnly());
        $this->assertFalse($second->fresh()->isReadOnly());
        $this->assertTrue($newest->fresh()->isReadOnly());

        // Nothing is added or changed…
        $this->put(route('credit-cards.update', $newest), ['name' => 'Otra'])->assertForbidden();
        $this->post(route('credit-cards.purchases.store', $newest), [
            'concept' => 'Super',
            'date' => today()->toDateString(),
            'amount' => '100',
        ])->assertForbidden();
        $this->post(route('credit-cards.payments.store', $newest), [
            'date' => today()->toDateString(),
            'amount' => '100',
        ])->assertForbidden();
        $this->delete(route('purchases.destroy', $purchase))->assertForbidden();
        $this->put(route('credit-cards.reconciliation.update', $newest), ['to_avoid_interest' => '100'])->assertForbidden();

        $this->assertSame(1, $newest->purchases()->count());
        $this->assertSame(0, $newest->payments()->count());

        // …but it can be seen, reconciliation included, and deleted
        $this->get(route('credit-cards.show', $newest))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('readOnly', true));
        $this->get(route('credit-cards.reconciliation.show', $newest))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('readOnly', true));
        $this->get(route('credit-cards.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('creditCards.data', fn ($cards) => collect($cards)->where('read_only', true)->pluck('id')->all() === [$newest->id]));

        $this->delete(route('credit-cards.destroy', $newest))->assertRedirect(route('credit-cards.index'));
        $this->assertNull(CreditCard::withTrashed()->find($newest->id));
    }

    #[Test]
    public function the_cards_within_the_limit_keep_working(): void
    {
        $user = User::factory()->subscribed()->create();
        [$oldest] = $this->threeCards($user);
        $user->forceFill(['subscription' => Subscription::Free])->save();

        $this->actingAs($user->fresh())
            ->post(route('credit-cards.payments.store', $oldest), [
                'date' => today()->toDateString(),
                'amount' => '100',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame(1, $oldest->payments()->count());
    }

    #[Test]
    public function deleting_a_card_frees_a_place(): void
    {
        $user = User::factory()->subscribed()->create();
        [$oldest, $second, $newest] = $this->threeCards($user);
        $user->forceFill(['subscription' => Subscription::Free])->save();

        $this->actingAs($user->fresh())->delete(route('credit-cards.destroy', $oldest));

        $this->assertFalse($newest->fresh()->isReadOnly());
    }
}
