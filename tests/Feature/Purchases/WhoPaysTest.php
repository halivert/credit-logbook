<?php

namespace Tests\Feature\Purchases;

use App\CreditCards\CreditCard;
use App\Purchases\Purchase;
use App\Purchases\PurchaseShare;
use App\Savings\Replenishment;
use App\Savings\Saving;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Who pays part of the purchases owes all of it from the start, less what
 * they paid, like a row per person crossed out as they pay.
 *
 * Closing on the 20th, today is November 27th:
 * - Micheladas, November 10th: $1,000, Ana and Beto $250 each; this closing
 * - Lavadora, September 15th: 12 × $100, Emergencia pays $600; the 3rd
 *   installment this closing, the 4th next
 */
class WhoPaysTest extends TestCase
{
    use RefreshDatabase;

    private CreditCard $creditCard;

    private PurchaseShare $ana;

    private PurchaseShare $beto;

    private PurchaseShare $emergencia;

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

        $micheladas = $this->purchase(['concept' => 'Micheladas', 'date' => '2026-11-10', 'amount' => '1000']);
        $this->ana = $micheladas->shares()->create(['name' => 'Ana', 'amount' => '250']);
        $this->beto = $micheladas->shares()->create(['name' => 'Beto', 'amount' => '250']);

        $lavadora = $this->purchase([
            'concept' => 'Lavadora',
            'date' => '2026-09-15',
            'amount' => '1200',
            'installment_count' => 12,
            'installment_amount' => '100',
        ]);
        $this->emergencia = $lavadora->shares()->create(['name' => 'Emergencia', 'amount' => '600']);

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

    private function pay(PurchaseShare $share, string $amount)
    {
        return $this->put(route('purchase-shares.update', $share), ['amount' => $amount]);
    }

    private function assertOwed(array $expected): void
    {
        $this->get(route('who-pays.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where(
                'people',
                fn ($people) => collect($people)->mapWithKeys(fn ($person) => [$person['name'] => (float) $person['owed']])->all() === $expected,
            ));
    }

    #[Test]
    public function each_one_owes_their_whole_part_from_the_start(): void
    {
        $this->get(route('who-pays.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('people.0.name', 'Ana')
                ->where('people.0.shares.0.concept', 'Micheladas')
                ->where('people.0.shares.0.card_name', 'Oro')
                ->where('paid', []));

        // In installments too: all of it, not only what's billed so far
        $this->assertOwed(['Ana' => 250.0, 'Beto' => 250.0, 'Emergencia' => 600.0]);
    }

    #[Test]
    public function what_someone_pays_is_taken_off_their_part_only(): void
    {
        $this->pay($this->ana, '100')->assertSessionHasNoErrors();

        $this->assertOwed(['Ana' => 150.0, 'Beto' => 250.0, 'Emergencia' => 600.0]);
    }

    #[Test]
    public function paid_in_full_they_leave_the_list_and_can_be_unticked(): void
    {
        $this->pay($this->beto, '250')->assertSessionHasNoErrors();

        $this->get(route('who-pays.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('paid.0.name', 'Beto')
                ->where('paid.0.paid', 250));
        $this->assertOwed(['Ana' => 250.0, 'Emergencia' => 600.0]);

        $this->pay($this->beto, '0')->assertSessionHasNoErrors();

        $this->assertOwed(['Ana' => 250.0, 'Beto' => 250.0, 'Emergencia' => 600.0]);
    }

    #[Test]
    public function nobody_pays_more_than_their_part(): void
    {
        $this->pay($this->ana, '250.01')->assertSessionHasErrors('amount');

        $this->assertSame('0.00', $this->ana->fresh()->paid);
    }

    #[Test]
    public function the_same_name_written_differently_is_one_person(): void
    {
        $this->purchase(['concept' => 'Tacos', 'date' => '2026-11-20', 'amount' => '300'])
            ->shares()->create(['name' => 'ana', 'amount' => '100']);

        $this->assertOwed(['Ana' => 350.0, 'Beto' => 250.0, 'Emergencia' => 600.0]);
    }

    #[Test]
    public function a_read_only_card_is_not_marked(): void
    {
        // The free plan writes to the 2 oldest cards
        CreditCard::factory()->count(2)->for($this->creditCard->user)->create(['created_at' => now()->subYear()]);

        $this->pay($this->ana, '10')->assertForbidden();

        $this->get(route('who-pays.index'))
            ->assertInertia(fn (Assert $page) => $page->where('people.0.shares.0.read_only', true));
    }

    #[Test]
    public function nobody_sees_nor_marks_someone_elses(): void
    {
        $this->actingAs(CreditCard::factory()->create()->user);

        $this->pay($this->beto, '10')->assertNotFound();
        $this->assertOwed([]);
    }

    #[Test]
    public function what_has_no_name_is_its_part_of_what_is_still_to_save(): void
    {
        // Half of Micheladas and half of each installment: $500 + $50 + $50
        $this->get(route('who-pays.index'))
            ->assertInertia(fn (Assert $page) => $page->where('unassigned', 600));

        $this->put(route('savings.update', $this->ana->purchase_id), [
            'closing_date' => '2026-11-20',
            'amount' => '400',
        ])->assertSessionHasNoErrors();

        // Nobody paid: the $400 saved are the default's, $100 of its part left
        $this->get(route('who-pays.index'))
            ->assertInertia(fn (Assert $page) => $page->where('unassigned', 200));
    }

    #[Test]
    public function what_someone_pays_is_saved_too_and_not_counted_as_the_defaults(): void
    {
        $this->pay($this->ana, '250')
            ->assertSessionHas('status', 'También se guardaron $250.00 en Guardado.');

        $this->assertSaved($this->ana->purchase_id, '2026-11-20', '250.00');

        // Ana's $250 saved don't lower the default's $500
        $this->get(route('who-pays.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('unassigned', 600)
                ->where('status', 'También se guardaron $250.00 en Guardado.'));

        $this->pay($this->ana, '0')
            ->assertSessionHas('status', 'También se quitaron $250.00 de Guardado.');

        $this->assertSaved($this->ana->purchase_id, '2026-11-20', '0.00');
    }

    #[Test]
    public function it_is_saved_on_top_of_what_was_already_saved_up_to_the_charge(): void
    {
        $this->put(route('savings.update', $this->ana->purchase_id), [
            'closing_date' => '2026-11-20',
            'amount' => '900',
        ])->assertSessionHasNoErrors();

        $this->pay($this->ana, '250')
            ->assertSessionHas('status', 'También se guardaron $100.00 en Guardado.');

        $this->assertSaved($this->ana->purchase_id, '2026-11-20', '1000.00');
    }

    #[Test]
    public function unticked_only_what_their_payment_saved_is_taken_back(): void
    {
        // Saved whole by hand: Ana's payment adds nothing
        $this->put(route('savings.update', $this->ana->purchase_id), [
            'closing_date' => '2026-11-20',
            'amount' => '1000',
        ])->assertSessionHasNoErrors();

        $this->pay($this->ana, '250')->assertSessionMissing('status');
        $this->pay($this->ana, '0')->assertSessionMissing('status');

        $this->assertSaved($this->ana->purchase_id, '2026-11-20', '1000.00');

        // Of $900 by hand, Ana's $100 are taken back, not her $250
        $this->put(route('savings.update', $this->ana->purchase_id), [
            'closing_date' => '2026-11-20',
            'amount' => '900',
        ]);
        $this->pay($this->ana, '250');
        $this->pay($this->ana, '0')
            ->assertSessionHas('status', 'También se quitaron $100.00 de Guardado.');

        $this->assertSaved($this->ana->purchase_id, '2026-11-20', '900.00');
    }

    #[Test]
    public function what_someone_paid_is_unmarked_in_who_pays_not_in_guardado(): void
    {
        $this->pay($this->ana, '250');

        $this->put(route('savings.update', $this->ana->purchase_id), [
            'closing_date' => '2026-11-20',
            'amount' => '100',
        ])->assertSessionHasErrors(['amount' => 'Ya pagaron 250.00 en Quién paga: desmárcalo ahí.']);

        // Above it, the rest is the default's, marked by hand
        $this->put(route('savings.update', $this->ana->purchase_id), [
            'closing_date' => '2026-11-20',
            'amount' => '400',
        ])->assertSessionHasNoErrors();

        $this->pay($this->ana, '0');

        $this->assertSaved($this->ana->purchase_id, '2026-11-20', '150.00');
    }

    #[Test]
    public function one_person_paying_all_of_it_is_marked_on_either_page(): void
    {
        $tacos = $this->purchase(['concept' => 'Tacos', 'date' => '2026-11-25', 'amount' => '200']);
        $carlos = $tacos->shares()->create(['name' => 'Carlos', 'amount' => '200']);

        // Saved in Guardado: Carlos paid it
        $this->put(route('savings.update', $tacos), [
            'closing_date' => '2026-12-20',
            'amount' => '50',
        ])->assertSessionHasNoErrors();

        $this->assertSame('50.00', $carlos->fresh()->paid);

        // Paid in Quién paga, saved; lowered in Guardado, paid less
        $this->pay($carlos, '200');
        $this->assertSaved($tacos->id, '2026-12-20', '200.00');

        $this->put(route('savings.update', $tacos), [
            'closing_date' => '2026-12-20',
            'amount' => '0',
        ])->assertSessionHasNoErrors();

        $this->assertSame('0.00', $carlos->fresh()->paid);
        $this->assertSaved($tacos->id, '2026-12-20', '0.00');
    }

    #[Test]
    public function guardado_says_who_still_owes_their_part(): void
    {
        $this->pay($this->beto, '250');

        $this->get(route('savings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('cards.0.charges', fn ($charges) => collect($charges)->firstWhere('concept', 'Micheladas')['who'] === 'Ana'));
    }

    #[Test]
    public function in_installments_it_is_marked_by_hand(): void
    {
        $this->pay($this->emergencia, '600')->assertSessionMissing('status');

        $this->assertDatabaseCount('savings', 0);
    }

    #[Test]
    public function a_closing_paid_before_guardado_is_skipped_and_one_followed_is_put_back(): void
    {
        $tacos = $this->purchase(['concept' => 'Tacos', 'date' => '2026-10-05', 'amount' => '300']);
        $carlos = $tacos->shares()->create(['name' => 'Carlos', 'amount' => '100']);

        // October was paid before the card was followed in Guardado
        $this->pay($carlos, '100')->assertSessionMissing('status');
        $this->assertDatabaseCount('savings', 0);
        $this->pay($carlos, '0');

        // Followed from October on: it's put back
        $this->put(route('savings.update', $this->emergencia->purchase_id), [
            'closing_date' => '2026-10-20',
            'amount' => '10',
        ])->assertSessionHasNoErrors();

        $this->pay($carlos, '100')
            ->assertSessionHas('status', 'También se guardaron $100.00 en Guardado.');

        $this->assertSaved($tacos->id, '2026-10-20', '100.00');
        $this->assertNotNull(Saving::query()->where('purchase_id', $tacos->id)->sole()->replenished_at);
    }

    #[Test]
    public function what_was_taken_from_the_pockets_for_someone_is_theirs_too(): void
    {
        $this->post(route('replenishments.store'), [
            'date' => '2026-11-26',
            'concept' => 'Préstamo',
            'name' => 'ana',
            'amount' => '300',
        ])->assertSessionHasNoErrors();

        $loan = Replenishment::query()->sole();

        $this->assertOwed(['Ana' => 550.0, 'Beto' => 250.0, 'Emergencia' => 600.0]);
        $this->get(route('who-pays.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('people.0.shares.1.kind', 'replenishment')
                ->where('people.0.shares.1.card_name', null));

        // Marked in Quién paga or in Guardado, it's put back
        $this->put(route('replenishments.update', $loan), ['amount' => '300'])->assertSessionHasNoErrors();

        $this->assertNotNull($loan->fresh()->repaid_at);
        $this->assertOwed(['Ana' => 250.0, 'Beto' => 250.0, 'Emergencia' => 600.0]);
        $this->get(route('who-pays.index'))
            ->assertInertia(fn (Assert $page) => $page->where('paid.0.concept', 'Préstamo'));
    }

    #[Test]
    public function what_was_taken_with_nobody_is_not_on_the_list(): void
    {
        $this->post(route('replenishments.store'), [
            'date' => '2026-11-26',
            'concept' => 'Transferencia',
            'name' => '',
            'amount' => '300',
        ])->assertSessionHasNoErrors();

        $this->assertNull(Replenishment::query()->sole()->name);
        $this->assertOwed(['Ana' => 250.0, 'Beto' => 250.0, 'Emergencia' => 600.0]);
    }

    #[Test]
    public function to_put_back_says_who_still_owes_their_part(): void
    {
        // Followed in Guardado from October on: the rest of October's
        // installment is to put back
        $this->put(route('savings.update', $this->emergencia->purchase_id), [
            'closing_date' => '2026-10-20',
            'amount' => '10',
        ])->assertSessionHasNoErrors();

        $this->post(route('replenishments.store'), [
            'date' => '2026-11-26',
            'concept' => 'Préstamo',
            'name' => 'Ana',
            'amount' => '300',
        ]);

        $this->get(route('savings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('replenish.charges.0.concept', 'Lavadora · mensualidad 2 de 12')
                ->where('replenish.charges.0.who', 'Emergencia')
                ->where('replenish.manual.0.name', 'Ana')
                ->where('shareNames', ['Ana', 'Beto', 'Emergencia']));

        // Paid in full, nobody owes it any more
        $this->pay($this->emergencia, '600');

        $this->get(route('savings.index'))
            ->assertInertia(fn (Assert $page) => $page->where('replenish.charges.0.who', null));
    }

    #[Test]
    public function who_pays_all_of_an_installment_purchase_owes_each_one_as_it_comes(): void
    {
        $coros = $this->purchase([
            'concept' => 'Coros',
            'date' => '2026-09-06',
            'amount' => '2802',
            'installment_count' => 6,
            'installment_amount' => '467',
        ]);
        $coros->shares()->create(['name' => 'Halí', 'amount' => '2802']);

        // This closing's 3rd and the next's 4th, not all of it
        $this->assertOwed(['Ana' => 250.0, 'Beto' => 250.0, 'Emergencia' => 600.0, 'Halí' => 934.0]);
        $this->get(route('who-pays.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('people.3.shares.0.kind', 'charge')
                ->where('people.3.shares.0.concept', 'Coros · mensualidad 3 de 6')
                ->where('people.3.shares.0.closing_date', '2026-11-20'));

        // Marked here or in Guardado, it's the same: saved
        $this->put(route('savings.update', $coros), [
            'closing_date' => '2026-11-20',
            'amount' => '467',
        ])->assertSessionHasNoErrors();

        $this->assertSaved($coros->id, '2026-11-20', '467.00');
        $this->assertOwed(['Ana' => 250.0, 'Beto' => 250.0, 'Emergencia' => 600.0, 'Halí' => 467.0]);
        $this->get(route('who-pays.index'))->assertInertia(fn (Assert $page) => $page->has('paid', 0));
    }

    private function assertSaved(string $purchaseId, string $closing, string $amount): void
    {
        $this->assertSame($amount, number_format((float) Saving::query()
            ->where('purchase_id', $purchaseId)
            ->whereDate('closing_date', $closing)
            ->value('amount'), 2, '.', ''));
    }

    #[Test]
    public function a_purchase_nobody_was_given_counts_whole(): void
    {
        $this->purchase(['concept' => 'Tacos', 'date' => '2026-11-25', 'amount' => '200']);

        $this->get(route('who-pays.index'))
            ->assertInertia(fn (Assert $page) => $page->where('unassigned', 800));
    }
}
