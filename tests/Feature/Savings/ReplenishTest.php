<?php

namespace Tests\Feature\Savings;

use App\CreditCards\CreditCard;
use App\Payments\Payment;
use App\Purchases\Purchase;
use App\Savings\Replenishment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Closing on the 20th, due on the 9th, today is November 27th.
 *
 * - Medicina, October 10th: $1,343, closing October 20th, paid
 * - Super, November 10th: $850.50, closing November 20th, unpaid
 */
class ReplenishTest extends TestCase
{
    use RefreshDatabase;

    private CreditCard $creditCard;

    private Purchase $medicina;

    private Purchase $super;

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

        $this->medicina = $this->purchase(['concept' => 'Medicina', 'date' => '2026-10-10', 'amount' => '1343']);
        $this->super = $this->purchase(['concept' => 'Super', 'date' => '2026-11-10', 'amount' => '850.50']);

        // October's closing paid in full
        Payment::factory()->for($this->creditCard)->create(['date' => '2026-11-05', 'amount' => '1343']);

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

    private function save(Purchase $purchase, string $amount, string $closing)
    {
        return $this->put(route('savings.update', $purchase), [
            'closing_date' => $closing,
            'amount' => $amount,
        ]);
    }

    #[Test]
    public function what_a_paid_closing_charged_without_saving_it_is_owed_to_the_pockets(): void
    {
        $this->save($this->medicina, '493', '2026-10-20')->assertSessionHasNoErrors();

        $this->get(route('savings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('replenish.total', 850)
                ->where('replenish.charges.0.concept', 'Medicina')
                ->where('replenish.charges.0.card_name', 'Oro')
                ->where('replenish.charges.0.closing_date', '2026-10-20')
                ->where('replenish.charges.0.saved', 493)
                // The unpaid closing is still the card's
                ->where('cards.0.charges.0.concept', 'Super'));
    }

    #[Test]
    public function putting_it_back_in_full_takes_it_off_the_list(): void
    {
        $this->save($this->medicina, '493', '2026-10-20');
        $this->save($this->medicina, '1343', '2026-10-20')->assertSessionHasNoErrors();

        $this->get(route('savings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('replenish.total', 0)
                ->where('replenish.charges', []));
    }

    #[Test]
    public function it_counts_from_the_first_closing_marked_as_saved(): void
    {
        // Nothing marked yet: the purchases from before aren't owed
        $this->get(route('savings.index'))
            ->assertInertia(fn (Assert $page) => $page->where('replenish.charges', []));

        // Marking this closing doesn't bring back October
        $this->save($this->super, '850.50', '2026-11-20');

        $this->get(route('savings.index'))
            ->assertInertia(fn (Assert $page) => $page->where('replenish.charges', []));
    }

    #[Test]
    public function the_latest_closing_once_paid_is_owed_too(): void
    {
        $this->save($this->medicina, '1343', '2026-10-20');
        $this->save($this->super, '800', '2026-11-20');

        Payment::factory()->for($this->creditCard)->create(['date' => '2026-11-26', 'amount' => '850.50']);

        $this->get(route('savings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('replenish.total', 50.5)
                ->where('replenish.charges.0.concept', 'Super')
                ->where('cards', []));
    }

    #[Test]
    public function money_taken_without_a_card_is_added_by_hand(): void
    {
        $this->post(route('replenishments.store'), [
            'date' => '2026-11-28',
            'concept' => 'Fisio',
            'amount' => '1600',
        ])->assertSessionHasNoErrors();

        $this->get(route('savings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('replenish.total', 1600)
                ->where('replenish.manual.0.concept', 'Fisio')
                ->where('replenish.manual.0.date', '2026-11-28'));
    }

    #[Test]
    public function it_is_put_back_part_by_part(): void
    {
        $fisio = Replenishment::factory()->for($this->creditCard->user)->create(['amount' => '1600']);

        $this->put(route('replenishments.update', $fisio), ['amount' => '600'])->assertSessionHasNoErrors();

        $this->get(route('savings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('replenish.total', 1000)
                ->where('replenish.manual.0.repaid', '600.00'));

        $this->put(route('replenishments.update', $fisio), ['amount' => '1600.01'])->assertSessionHasErrors('amount');
        $this->put(route('replenishments.update', $fisio), ['amount' => '1600'])->assertSessionHasNoErrors();

        // Off the list, kept as history
        $this->get(route('savings.index'))
            ->assertInertia(fn (Assert $page) => $page->where('replenish.manual', []));
        $this->assertModelExists($fisio);
    }

    #[Test]
    public function a_mistake_is_deleted(): void
    {
        $fisio = Replenishment::factory()->for($this->creditCard->user)->create();

        $this->delete(route('replenishments.destroy', $fisio))->assertRedirect();

        $this->assertModelMissing($fisio);
    }

    #[Test]
    public function nobody_touches_someone_elses(): void
    {
        $fisio = Replenishment::factory()->create(['amount' => '1600']);

        $this->put(route('replenishments.update', $fisio), ['amount' => '10'])->assertNotFound();
        $this->delete(route('replenishments.destroy', $fisio))->assertNotFound();

        $this->assertModelExists($fisio);
        $this->get(route('savings.index'))
            ->assertInertia(fn (Assert $page) => $page->where('replenish.manual', []));
    }

    #[Test]
    public function it_needs_a_concept_date_and_amount(): void
    {
        $this->post(route('replenishments.store'), ['date' => '28/11/2026', 'concept' => '', 'amount' => '0'])
            ->assertSessionHasErrors(['date', 'concept', 'amount']);

        $this->assertSame(0, Replenishment::query()->count());
    }
}
