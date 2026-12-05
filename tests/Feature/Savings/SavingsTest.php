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
 * Still to pay, whatever the closing: $850.50 + $100 + $200 + $100 =
 * $1,250.50.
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
    public function it_lists_what_each_card_still_charges_whatever_the_closing(): void
    {
        $this->get(route('savings.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Savings/Index')
                ->where('charged', 1250.5)
                ->where('base', 200)
                ->where('cards.0.name', 'Oro')
                ->where('cards.0.owed.to_avoid_interest', 1150.5)
                ->where('cards.0.owed.closing_date', '2026-11-20')
                ->where('cards.0.next_closing_date', '2026-12-20')
                ->where('cards.0.charges', fn ($charges) => collect($charges)->pluck('concept')->all() === [
                    'Super', 'Lavadora · mensualidad 3 de 6', 'Tacos', 'Lavadora · mensualidad 4 de 6',
                ]));
    }

    #[Test]
    public function what_is_saved_is_compared_with_what_is_still_to_pay(): void
    {
        $this->save($this->super, '850.50')->assertSessionHasNoErrors();
        $this->save($this->lavadora, '40')->assertSessionHasNoErrors();
        $this->save($this->tacos, '200', '2026-12-20')->assertSessionHasNoErrors();

        $this->get(route('savings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('saved', 1090.5)
                ->where('difference', -160)
                ->where('cards.0.charges.1.saved', 40)
                ->where('cards.0.charges.2.saved', 200));
    }

    #[Test]
    public function zero_unmarks_it(): void
    {
        $this->save($this->super, '850.50');
        $this->save($this->super, '0')->assertSessionHasNoErrors();

        $this->get(route('savings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('saved', 0)
                ->where('cards.0.charges.0.saved', 0));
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
                ->where('saved', 200)
                ->where('cards.0.charges.1.saved', 100)
                ->where('cards.0.charges.3.saved', 100));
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
                ->where('cards.0.owed', null)
                ->where('charged', 300)
                ->where('cards.0.charges', fn ($charges) => collect($charges)->pluck('concept')->all() === [
                    'Tacos', 'Lavadora · mensualidad 4 de 6',
                ]));
    }

    #[Test]
    public function savings_go_with_the_purchase(): void
    {
        $this->save($this->super, '850.50');

        $this->delete(route('purchases.destroy', $this->super));

        $this->assertSame(0, Saving::query()->count());
    }
}
