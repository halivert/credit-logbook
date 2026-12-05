<?php

namespace Tests\Feature;

use App\CreditCards\CreditCard;
use App\Enums\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Plans differ only in how many cards can be written to (PlanLimitTest):
 * every feature works in every plan.
 */
class PlanFeaturesTest extends TestCase
{
    use RefreshDatabase;

    public static function plans(): array
    {
        return collect(Subscription::cases())
            ->mapWithKeys(fn (Subscription $plan) => [$plan->value => [$plan]])
            ->all();
    }

    #[Test]
    #[DataProvider('plans')]
    public function every_plan_has_every_feature(Subscription $plan): void
    {
        $user = User::factory()->subscribed($plan)->create();
        // The free plan's whole allowance in use
        [$card] = CreditCard::factory()->for($user)->count(2)->create();
        $today = today()->toDateString();

        $this->actingAs($user);

        foreach (['credit-cards.index', 'savings.index', 'dispersion.index'] as $page) {
            $this->get(route($page))->assertOk();
        }
        $this->get(route('credit-cards.show', $card))->assertOk();
        $this->get(route('credit-cards.reconciliation.show', $card))->assertOk();

        $this->post(route('credit-cards.purchases.store', $card), [
            'concept' => 'Super',
            'date' => $today,
            'amount' => '100',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->post(route('credit-cards.purchases.store', $card), [
            'is_installment_purchase' => true,
            'concept' => 'Tele',
            'date' => $today,
            'amount' => '1200',
            'installment_count' => 12,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->post(route('credit-cards.payments.store', $card), [
            'date' => $today,
            'amount' => '100',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->put(route('credit-cards.reconciliation.update', $card), ['to_avoid_interest' => '100'])
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->put(route('credit-cards.update', $card), ['name' => 'Otra'])
            ->assertSessionHasNoErrors()->assertRedirect();

        foreach (['Renta', 'Viaje', 'Emergencia', 'Regalos'] as $pocket) {
            $this->post(route('pockets.store'), ['name' => $pocket, 'balance' => '500'])
                ->assertSessionHasNoErrors()->assertRedirect();
        }

        $this->assertSame(2, $card->purchases()->count());
        $this->assertSame(1, $card->payments()->count());
        $this->assertSame(4, $user->pockets()->count());
    }
}
