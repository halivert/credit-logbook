<?php

namespace Tests\Feature\Savings;

use App\CreditCards\CreditCard;
use App\Payments\Payment;
use App\Purchases\Purchase;
use App\Savings\Saving;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Closing on the 20th, due on the 9th, today is November 27th: this
 * closing is November 20th (October 21st to 20th), the next December 20th.
 *
 * - Super, November 10th: $850.50, this closing
 * - Lavadora, September 15th: 6 × $100, the 3rd this closing, the 4th next
 * - Tacos, November 25th: $200, next closing
 *
 * To pay this closing: $850.50 + 3 × $100 = $1,150.50.
 */
class SavingsTest extends TestCase
{
    use RefreshDatabase;

    private CreditCard $creditCard;

    private Purchase $super;

    private Purchase $lavadora;

    private Purchase $tacos;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-27 12:00', 'America/Mexico_City'));

        $this->creditCard = CreditCard::factory()->create([
            'name' => 'Oro',
            'closing_date' => 20,
            'due_date' => 9,
            'limit' => '30000',
            'timezone' => 'America/Mexico_City',
        ]);

        $this->super = $this->purchase(['concept' => 'Super', 'date' => '2026-11-10', 'amount' => '850.50']);
        $this->lavadora = $this->purchase([
            'concept' => 'Lavadora',
            'date' => '2026-09-15',
            'amount' => '600',
            'installment_count' => 6,
            'installment_amount' => '100',
        ]);
        $this->tacos = $this->purchase(['concept' => 'Tacos', 'date' => '2026-11-25', 'amount' => '200']);

        $this->actingAs($this->creditCard->user);
    }

    private function purchase(array $attributes): Purchase
    {
        return Purchase::factory()->for($this->creditCard)->create([
            'applied_on' => null,
            'installment_count' => null,
            'installment_amount' => null,
            'commission' => null,
            ...$attributes,
        ]);
    }

    private function save(Purchase $purchase, string $amount, string $closing = '2026-11-20')
    {
        return $this->put(route('savings.update', $purchase), [
            'closing_date' => $closing,
            'amount' => $amount,
        ]);
    }

    #[Test]
    public function it_lists_what_each_closing_charges_with_the_installment_of_each(): void
    {
        $this->get(route('savings.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Savings/Index')
                ->where('current.to_pay', 1150.5)
                ->where('current.base', 100)
                ->where('current.cards.0.name', 'Oro')
                ->where('current.cards.0.charges', fn ($charges) => collect($charges)->pluck('concept')->all() === [
                    'Super', 'Lavadora · mensualidad 3 de 6',
                ])
                ->where('next.charged', 300)
                ->where('next.base', 100)
                ->where('next.cards.0.charges', fn ($charges) => collect($charges)->pluck('concept')->all() === [
                    'Tacos', 'Lavadora · mensualidad 4 de 6',
                ]));
    }

    #[Test]
    public function what_is_saved_is_compared_with_the_payment_to_avoid_interest(): void
    {
        $this->save($this->super, '850.50')->assertSessionHasNoErrors();
        $this->save($this->lavadora, '40')->assertSessionHasNoErrors();

        $this->get(route('savings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('current.saved', 890.5)
                ->where('current.difference', -260)
                ->where('current.cards.0.charges.1.saved', 40));

        // All of this closing's charges saved, and still $200 short: what
        // is owed from before this period isn't a charge to mark
        $this->save($this->lavadora, '100');

        $this->get(route('savings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('current.saved', 950.5)
                ->where('current.difference', -200));
    }

    #[Test]
    public function zero_unmarks_it(): void
    {
        $this->save($this->super, '850.50');
        $this->save($this->super, '0')->assertSessionHasNoErrors();

        $this->assertSame(0, Saving::query()->count());
    }

    #[Test]
    public function each_installment_is_saved_in_its_own_closing(): void
    {
        $this->save($this->lavadora, '100');
        $this->save($this->lavadora, '100', '2026-12-20')->assertSessionHasNoErrors();
        $this->save($this->lavadora, '100', '2026-12-20');

        $this->assertSame(2, $this->lavadora->savings()->count());

        $this->get(route('savings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('current.saved', 100)
                ->where('next.saved', 100));
    }

    #[Test]
    public function it_cannot_save_more_than_the_charge(): void
    {
        $this->save($this->lavadora, '100.01')->assertSessionHasErrors('amount');
        $this->save($this->super, '-1')->assertSessionHasErrors('amount');

        $this->assertSame(0, Saving::query()->count());
    }

    #[Test]
    public function only_a_charge_the_purchase_has_at_a_closing(): void
    {
        // Not a closing date
        $this->save($this->super, '10', '2026-11-19')->assertSessionHasErrors('closing_date');
        // Tacos is charged in December
        $this->save($this->tacos, '10')->assertSessionHasErrors('closing_date');
        // Lavadora's 6 installments end in February
        $this->save($this->lavadora, '10', '2027-03-20')->assertSessionHasErrors('closing_date');

        $refund = $this->purchase(['concept' => 'Devolución', 'date' => '2026-11-12', 'amount' => '-50']);
        $this->save($refund, '10')->assertSessionHasErrors('closing_date');

        $this->assertSame(0, Saving::query()->count());
    }

    #[Test]
    public function nobody_saves_on_someone_elses_purchase(): void
    {
        $this->actingAs(CreditCard::factory()->create()->user);

        $this->save($this->super, '10')->assertNotFound();

        $this->assertSame(0, Saving::query()->count());
    }

    #[Test]
    public function a_paid_closing_leaves_the_list(): void
    {
        Payment::factory()->for($this->creditCard)->create(['date' => '2026-11-26', 'amount' => '1150.50']);

        $this->get(route('savings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('current.cards', [])
                ->where('current.to_pay', 0)
                ->where('next.charged', 300));
    }

    #[Test]
    public function savings_go_with_the_purchase(): void
    {
        $this->save($this->super, '850.50');

        $this->delete(route('purchases.destroy', $this->super));

        $this->assertSame(0, Saving::query()->count());
    }
}
