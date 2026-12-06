<?php

namespace Tests\Feature\Purchases;

use App\CreditCards\CreditCard;
use App\CreditCards\PeriodCharges;
use App\CreditCards\BillingCycle;
use App\Purchases\Purchase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * On the closing day the bank may still have purchases pending: they go to
 * the next statement, so they can be applied up to the next closing.
 *
 * Closing on the 20th, today is the closing day, November 20th.
 */
class PendingAtClosingTest extends TestCase
{
    use RefreshDatabase;

    private CreditCard $creditCard;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-20 12:00', 'America/Mexico_City'));

        $this->creditCard = CreditCard::factory()->create([
            'closing_date' => 20,
            'due_date' => 9,
            'timezone' => 'America/Mexico_City',
        ]);
    }

    private function store(array $data)
    {
        return $this->actingAs($this->creditCard->user)
            ->post(route('credit-cards.purchases.store', $this->creditCard), [
                'is_installment_purchase' => false,
                'concept' => 'Súper',
                'date' => '2026-11-20',
                'amount' => '500',
                ...$data,
            ]);
    }

    /** @return list<string> */
    private function chargedAt(string $closing): array
    {
        return PeriodCharges::of($this->creditCard, BillingCycle::day($closing))
            ->pluck('concept')
            ->all();
    }

    #[Test]
    public function a_purchase_applied_tomorrow_goes_to_the_next_closing(): void
    {
        $this->store(['applied_on' => '2026-11-21'])->assertSessionHasNoErrors();

        $this->assertSame([], $this->chargedAt('2026-11-20'));
        $this->assertSame(['Súper'], $this->chargedAt('2026-12-20'));

        $statement = $this->creditCard->statement();
        $this->assertSame('2026-11-20', $statement->closing->toDateString());
        $this->assertSame(0, $statement->closingBalanceCents);
        // Not charged yet, it will be
        $this->assertSame(0, $statement->periodChargesCents);
    }

    #[Test]
    public function it_can_be_applied_up_to_the_next_closing_and_not_after(): void
    {
        $this->store(['applied_on' => '2026-12-21'])->assertSessionHasErrors(['applied_on']);
        $this->assertSame(0, $this->creditCard->purchases()->count());

        $this->store(['applied_on' => '2026-12-20'])->assertSessionHasNoErrors();

        $purchase = $this->creditCard->purchases()->sole();

        $this->actingAs($this->creditCard->user)
            ->put(route('purchases.update', $purchase), [
                'concept' => 'Súper',
                'date' => '2026-11-20',
                'amount' => '500',
                'applied_on' => '2026-12-21',
            ])
            ->assertSessionHasErrors(['applied_on']);
    }

    #[Test]
    public function the_purchase_itself_cannot_be_in_the_future(): void
    {
        $this->store(['date' => '2026-11-21', 'applied_on' => '2026-11-21'])
            ->assertSessionHasErrors(['date']);
    }

    #[Test]
    public function installments_applied_later_start_at_the_closing_where_they_fall(): void
    {
        $this->store([
            'is_installment_purchase' => true,
            'concept' => 'Laptop',
            'amount' => '1200',
            'installment_count' => 12,
            'applied_on' => '2026-11-21',
        ])->assertSessionHasNoErrors();

        $purchase = $this->creditCard->purchases()->sole();

        $this->assertSame(0, $purchase->billed_installments);
        $this->assertSame([], $this->chargedAt('2026-11-20'));
        $this->assertSame(['Laptop · mensualidad 1 de 12'], $this->chargedAt('2026-12-20'));

        $this->travelTo(Carbon::parse('2026-12-20 12:00', 'America/Mexico_City'));

        $this->assertSame(1, $purchase->fresh()->billed_installments);
        $this->assertSame(10000, $this->creditCard->statement()->closingBalanceCents);
    }
}
