<?php

namespace Tests\Feature\Savings;

use App\CreditCards\CreditCard;
use App\Payments\Payment;
use App\Purchases\Purchase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Closing on the 20th, due on the 9th, today is November 27th: this
 * closing is November 20th, the next December 20th.
 *
 * - Super, November 10th: $850.50, Ana pays $500, this closing
 * - Lavadora, September 15th: 6 × $100, Ana pays $300 and Beto $120 of
 *   $600: half and a fifth of each installment, the 3rd this closing, the
 *   4th next
 * - Tacos, November 25th: $200, all the card holder's, next closing
 *
 * Ana owes $500 + $50 + $50 = $600, Beto $20 + $20 = $40.
 */
class OwedByPeopleTest extends TestCase
{
    use RefreshDatabase;

    private CreditCard $creditCard;

    private Purchase $super;

    private Purchase $lavadora;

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
        $this->super->shares()->create(['name' => 'Ana', 'amount' => '500']);

        $this->lavadora = $this->purchase([
            'concept' => 'Lavadora',
            'date' => '2026-09-15',
            'amount' => '600',
            'installment_count' => 6,
            'installment_amount' => '100',
        ]);
        $this->lavadora->shares()->create(['name' => 'Ana', 'amount' => '300']);
        $this->lavadora->shares()->create(['name' => 'Beto', 'amount' => '120']);

        $this->purchase(['concept' => 'Tacos', 'date' => '2026-11-25', 'amount' => '200']);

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

    private function save(Purchase $purchase, string $amount, string $closing = '2026-11-20'): void
    {
        $this->put(route('savings.update', $purchase), [
            'closing_date' => $closing,
            'amount' => $amount,
        ])->assertSessionHasNoErrors();
    }

    private function assertOwed(array $expected): void
    {
        $this->get(route('savings.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where(
                'owedByPeople',
                fn ($people) => collect($people)->mapWithKeys(fn ($person) => [$person['name'] => (float) $person['amount']])->all() === $expected,
            ));
    }

    #[Test]
    public function each_person_owes_their_part_of_what_is_still_to_pay(): void
    {
        $this->get(route('savings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('owedByPeople.0.name', 'Ana')
                ->where('owedByPeople.0.amount', 600)
                ->where('owedByPeople.0.charges', fn ($charges) => collect($charges)->pluck('concept')->all() === [
                    'Super', 'Lavadora · mensualidad 3 de 6', 'Lavadora · mensualidad 4 de 6',
                ])
                ->where('owedByPeople.0.charges.0.card_name', 'Oro')
                ->where('owedByPeople.1.name', 'Beto')
                ->where('owedByPeople.1.amount', 40));
    }

    #[Test]
    public function what_is_saved_covers_the_others_before_the_card_holder(): void
    {
        $this->save($this->super, '400');
        // The whole of Ana's and Beto's part of the installment
        $this->save($this->lavadora, '70');

        $this->assertOwed(['Ana' => 150.0, 'Beto' => 20.0]);
    }

    #[Test]
    public function someone_with_everything_saved_owes_nothing(): void
    {
        $this->save($this->lavadora, '100');
        $this->save($this->lavadora, '100', '2026-12-20');

        $this->assertOwed(['Ana' => 500.0]);
    }

    #[Test]
    public function a_closing_paid_without_their_part_saved_is_still_owed_until_it_is_put_back(): void
    {
        $this->save($this->super, '300');
        // The November statement: Super and three installments
        Payment::factory()->for($this->creditCard)->create(['date' => '2026-11-25', 'amount' => '1150.50']);

        // Now owed to the pockets: $550.50 of Super, the 3rd installment
        $this->assertOwed(['Ana' => 300.0, 'Beto' => 40.0]);

        $this->save($this->super, '850.50');

        $this->assertOwed(['Ana' => 100.0, 'Beto' => 40.0]);
    }

    #[Test]
    public function the_same_name_written_differently_is_one_person(): void
    {
        $this->lavadora->shares()->get()->firstWhere('name', 'Ana')->update(['name' => 'ana']);

        $this->assertOwed(['Ana' => 600.0, 'Beto' => 40.0]);
    }

    #[Test]
    public function nobody_appears_when_no_purchase_is_shared(): void
    {
        $this->super->shares()->delete();
        $this->lavadora->shares()->delete();

        $this->assertOwed([]);
    }
}
