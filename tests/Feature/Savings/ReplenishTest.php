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
 * What's owed to the savings pockets: the card got paid with money that
 * wasn't set aside, or money was taken from them without a card.
 *
 * Closing on the 20th, due on the 9th, today is November 27th.
 *
 * - Medicina, October 10th: $1,343, closing October 20th, paid November 5th
 * - Super, November 10th: $850.50, closing November 20th, not paid yet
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

        $this->today();

        $this->creditCard = $this->card(['name' => 'Oro']);

        $this->medicina = $this->purchase($this->creditCard, ['concept' => 'Medicina', 'date' => '2026-10-10', 'amount' => '1343']);
        $this->super = $this->purchase($this->creditCard, ['concept' => 'Super', 'date' => '2026-11-10', 'amount' => '850.50']);

        Payment::factory()->for($this->creditCard)->create(['date' => '2026-11-05', 'amount' => '1343']);

        $this->actingAs($this->creditCard->user);
    }

    #[Test]
    public function what_a_paid_closing_charged_without_being_saved_is_owed_to_the_pockets(): void
    {
        $this->beforeOctoberWasPaid(fn () => $this->save($this->medicina, '493', '2026-10-20'));

        $this->assertOwed(850, fn (Assert $page) => $page
            ->where('replenish.charges.0.concept', 'Medicina')
            ->where('replenish.charges.0.saved', 493));
    }

    #[Test]
    public function a_closing_not_paid_yet_is_still_owed_to_the_card(): void
    {
        $this->save($this->super, '0.01', '2026-11-20');

        $this->assertOwed(0, fn (Assert $page) => $page
            ->where('replenish.charges', [])
            ->where('cards.0.charges.0.concept', 'Super'));
    }

    #[Test]
    public function what_is_put_back_in_full_goes_to_the_history(): void
    {
        $this->beforeOctoberWasPaid(fn () => $this->save($this->medicina, '493', '2026-10-20'));

        $this->save($this->medicina, '1343', '2026-10-20')->assertSessionHasNoErrors();

        $this->assertOwed(0, fn (Assert $page) => $page
            ->where('replenish.charges', [])
            ->where('replenish.history.0.concept', 'Medicina')
            ->where('replenish.history.0.repaid_at', '2026-11-27'));
    }

    #[Test]
    public function unticking_it_in_the_history_owes_it_again(): void
    {
        $this->beforeOctoberWasPaid(fn () => $this->save($this->medicina, '493', '2026-10-20'));
        $this->save($this->medicina, '1343', '2026-10-20');

        $this->save($this->medicina, '0', '2026-10-20');

        $this->assertOwed(1343, fn (Assert $page) => $page->where('replenish.history', []));
    }

    #[Test]
    public function what_was_saved_before_the_card_was_paid_was_never_owed(): void
    {
        $this->beforeOctoberWasPaid(fn () => $this->save($this->medicina, '1343', '2026-10-20'));

        $this->assertOwed(0, fn (Assert $page) => $page
            ->where('replenish.charges', [])
            ->where('replenish.history', []));
    }

    #[Test]
    public function a_card_is_counted_from_the_first_closing_marked_on_it(): void
    {
        // Nothing marked: what was bought before using it isn't owed
        $this->assertOwed(0);

        // Marking November doesn't bring back October
        $this->save($this->super, '850.50', '2026-11-20');

        $this->assertOwed(0);
    }

    #[Test]
    public function a_card_never_marked_is_not_paid_from_the_pockets(): void
    {
        $this->beforeOctoberWasPaid(fn () => $this->save($this->medicina, '1343', '2026-10-20'));

        $other = $this->card(['name' => 'Azul'], $this->creditCard->user);
        $this->purchase($other, ['date' => '2026-10-10', 'amount' => '500']);
        Payment::factory()->for($other)->create(['date' => '2026-11-05', 'amount' => '500']);

        $this->assertOwed(0);
    }

    #[Test]
    public function the_latest_closing_once_paid_is_owed_too(): void
    {
        $this->beforeOctoberWasPaid(fn () => $this->save($this->medicina, '1343', '2026-10-20'));
        $this->save($this->super, '800', '2026-11-20');

        Payment::factory()->for($this->creditCard)->create(['date' => '2026-11-26', 'amount' => '850.50']);

        $this->assertOwed(50.5, fn (Assert $page) => $page
            ->where('replenish.charges.0.concept', 'Super')
            ->where('cards', []));
    }

    #[Test]
    public function money_taken_without_a_card_is_owed_and_put_back_part_by_part(): void
    {
        $this->post(route('replenishments.store'), [
            'date' => '2026-11-24',
            'concept' => 'Fisio',
            'amount' => '1600',
        ])->assertSessionHasNoErrors();
        $fisio = Replenishment::query()->sole();

        $this->assertOwed(1600);

        $this->repay($fisio, '600');
        $this->assertOwed(1000, fn (Assert $page) => $page->where('replenish.manual.0.repaid', '600.00'));

        $this->repay($fisio, '1600');
        $this->assertOwed(0, fn (Assert $page) => $page
            ->where('replenish.manual', [])
            ->where('replenish.history.0.concept', 'Fisio'));

        // A mistake: back on the list
        $this->repay($fisio, '0');
        $this->assertOwed(1600, fn (Assert $page) => $page->where('replenish.history', []));
    }

    #[Test]
    public function no_more_is_put_back_than_what_was_owed(): void
    {
        $fisio = Replenishment::factory()->for($this->creditCard->user)->create(['amount' => '1600']);

        $this->repay($fisio, '1600.01')->assertSessionHasErrors('amount');

        $this->beforeOctoberWasPaid(fn () => $this->save($this->medicina, '493', '2026-10-20'));
        $this->save($this->medicina, '1343.01', '2026-10-20')->assertSessionHasErrors('amount');

        $this->assertOwed(1600 + 850);
    }

    #[Test]
    public function what_is_missing_adds_up_the_cards_and_the_pockets(): void
    {
        // The card is missing $50.50 of Super, the pockets $1,600 of Fisio
        $this->save($this->super, '800', '2026-11-20');
        Replenishment::factory()->for($this->creditCard->user)->create(['amount' => '1600']);

        $this->get(route('savings.index'))
            ->assertInertia(fn (Assert $page) => $page->where('missing', 1650.5));
    }

    #[Test]
    public function saving_more_for_the_cards_does_not_cover_the_pockets(): void
    {
        // Super saved in full, but Fisio is still owed
        $this->save($this->super, '850.50', '2026-11-20');
        Replenishment::factory()->for($this->creditCard->user)->create(['amount' => '1600']);

        $this->get(route('savings.index'))
            ->assertInertia(fn (Assert $page) => $page->where('missing', 1600));
    }

    #[Test]
    public function a_read_only_card_is_not_marked_nor_put_back(): void
    {
        // The free plan writes to the 2 oldest cards
        $this->card([], $this->creditCard->user, now()->subYear());
        $this->card([], $this->creditCard->user, now()->subYear());

        $this->save($this->super, '850.50', '2026-11-20')->assertForbidden();
        $this->save($this->medicina, '1343', '2026-10-20')->assertForbidden();

        // What's taken without a card doesn't depend on any
        $this->post(route('replenishments.store'), [
            'date' => '2026-11-24',
            'concept' => 'Fisio',
            'amount' => '1600',
        ])->assertSessionHasNoErrors();

        $this->assertOwed(1600, fn (Assert $page) => $page->where('cards.0.read_only', true));
    }

    #[Test]
    public function a_mistaken_entry_is_deleted_and_no_longer_owed(): void
    {
        $fisio = Replenishment::factory()->for($this->creditCard->user)->create(['amount' => '1600']);

        $this->delete(route('replenishments.destroy', $fisio))->assertRedirect();

        $this->assertOwed(0);
    }

    #[Test]
    public function nobody_touches_someone_elses(): void
    {
        $fisio = Replenishment::factory()->create(['amount' => '1600']);

        $this->repay($fisio, '10')->assertNotFound();
        $this->delete(route('replenishments.destroy', $fisio))->assertNotFound();

        $this->assertModelExists($fisio);
        $this->assertOwed(0);
    }

    #[Test]
    public function an_entry_needs_a_concept_date_and_amount(): void
    {
        $this->post(route('replenishments.store'), ['date' => '28/11/2026', 'concept' => '', 'amount' => '0'])
            ->assertSessionHasErrors(['date', 'concept', 'amount']);

        $this->assertSame(0, Replenishment::query()->count());
    }

    private function today(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 12:00', 'America/Mexico_City'));
    }

    /** Saved on time: October's closing wasn't paid yet */
    private function beforeOctoberWasPaid(callable $callback): void
    {
        $this->travelTo(Carbon::parse('2026-10-25 12:00', 'America/Mexico_City'));
        $callback();
        $this->today();
    }

    private function assertOwed(float|int $total, ?callable $also = null): void
    {
        $this->get(route('savings.index'))
            ->assertInertia(fn (Assert $page) => $also
                ? $also($page->where('replenish.total', $total))
                : $page->where('replenish.total', $total));
    }

    private function card(array $attributes = [], $user = null, $createdAt = null): CreditCard
    {
        return CreditCard::factory()
            ->when($user, fn ($factory) => $factory->for($user))
            ->create([
                'closing_date' => 20,
                'due_date' => 9,
                'limit' => '30000',
                'timezone' => 'America/Mexico_City',
                ...($createdAt ? ['created_at' => $createdAt] : []),
                ...$attributes,
            ]);
    }

    private function purchase(CreditCard $creditCard, array $attributes): Purchase
    {
        return Purchase::factory()->for($creditCard)->create([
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

    private function repay(Replenishment $replenishment, string $amount)
    {
        return $this->put(route('replenishments.update', $replenishment), ['amount' => $amount]);
    }
}
