<?php

namespace Tests\Feature\Savings;

use App\CreditCards\CreditCard;
use App\Models\User;
use App\Payments\Payment;
use App\Purchases\Purchase;
use App\Savings\Pocket;
use App\Savings\Replenishment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The savings pockets: how much each has, checked against what's saved,
 * and how a payment is split among them.
 */
class DispersionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-27 12:00', 'America/Mexico_City'));

        $this->user = User::factory()->create();

        $this->actingAs($this->user);
    }

    #[Test]
    public function each_pocket_pays_the_part_of_the_total_it_holds(): void
    {
        $this->pocket('Vere', '8000');
        $this->pocket('Halí', '2000');

        $this->get(route('dispersion.index', ['monto' => '6183']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('pockets.0.share', 0.8)
                ->where('split.0.name', 'Vere')
                ->where('split.0.amount', 4946.4)
                ->where('split.1.name', 'Halí')
                ->where('split.1.amount', 1236.6));
    }

    #[Test]
    public function it_splits_what_is_left_to_pay_of_the_cards_unless_told_otherwise(): void
    {
        $this->pocket('Vere', '8000');
        $this->pocket('Halí', '2000');
        $this->unpaidSuper();

        $this->get(route('dispersion.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('toPay', 850.5)
                ->where('amount', 850.5)
                ->where('split.0.amount', 680.4)
                ->where('split.1.amount', 170.1));
    }

    #[Test]
    public function the_parts_add_up_to_the_cent(): void
    {
        $this->pocket('A', '1000');
        $this->pocket('B', '1000');
        $this->pocket('C', '1000');

        $this->get(route('dispersion.index', ['monto' => '100']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('split.0.amount', 33.33)
                ->where('split.1.amount', 33.34)
                ->where('split.2.amount', 33.33));
    }

    #[Test]
    public function empty_pockets_pay_the_same(): void
    {
        $this->pocket('Vere', '0');
        $this->pocket('Halí', '0');

        $this->get(route('dispersion.index', ['monto' => '100']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('split.0.amount', 50)
                ->where('split.1.amount', 50));
    }

    #[Test]
    public function the_pockets_should_have_what_is_saved_minus_what_was_taken_from_them(): void
    {
        // $850.50 saved for Super, $600 of Fisio taken and not put back
        $this->save($this->unpaidSuper(), '850.50');
        Replenishment::factory()->for($this->user)->create(['amount' => '600']);
        $this->pocket('Vere', '250.50');

        $this->get(route('dispersion.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('expected', 250.5)
                ->where('inPockets', 250.5)
                ->where('difference', 0));
    }

    #[Test]
    public function what_was_already_paid_of_a_closing_is_not_expected_in_the_pockets(): void
    {
        $super = $this->unpaidSuper();
        $pay = fn (string $amount) => Payment::factory()->for($super->creditCard)
            ->create(['date' => '2026-11-26', 'amount' => $amount]);
        $assertExpected = fn (float|int $expected) => $this->get(route('dispersion.index'))
            ->assertInertia(fn (Assert $page) => $page->where('expected', $expected));

        // A card never marked isn't paid from the pockets
        $pay('300');
        $assertExpected(0);

        // Marked: that money is already at the bank
        $this->save($super, '300');
        $assertExpected(0);

        // The rest is set aside, and then paid
        $this->save($super, '850.50');
        $assertExpected(550.5);
        $pay('550.50');
        $assertExpected(0);
    }

    #[Test]
    public function more_in_the_pockets_than_marked_is_left_over_and_less_is_missing(): void
    {
        $this->save($this->unpaidSuper(), '850.50');
        $vere = $this->pocket('Vere', '1000');

        $this->get(route('dispersion.index'))
            ->assertInertia(fn (Assert $page) => $page->where('difference', 149.5));

        // Updated from the bank
        $this->put(route('pockets.update', $vere), ['name' => 'Vere', 'balance' => '800'])
            ->assertSessionHasNoErrors();

        $this->get(route('dispersion.index'))
            ->assertInertia(fn (Assert $page) => $page->where('difference', -50.5));
    }

    #[Test]
    public function a_deleted_pocket_no_longer_pays(): void
    {
        $this->pocket('Vere', '8000');
        $halí = $this->pocket('Halí', '2000');

        $this->delete(route('pockets.destroy', $halí))->assertRedirect();

        $this->get(route('dispersion.index', ['monto' => '6183']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('split', 1)
                ->where('split.0.amount', 6183));
    }

    #[Test]
    public function nobody_touches_someone_elses(): void
    {
        $pocket = Pocket::factory()->create(['balance' => '100']);

        $this->put(route('pockets.update', $pocket), ['name' => 'Mío', 'balance' => '0'])->assertNotFound();
        $this->delete(route('pockets.destroy', $pocket))->assertNotFound();

        $this->assertSame('100.00', $pocket->fresh()->balance);
        $this->get(route('dispersion.index'))
            ->assertInertia(fn (Assert $page) => $page->where('pockets', []));
    }

    #[Test]
    public function a_pocket_needs_a_name_and_a_balance_not_below_zero(): void
    {
        $this->post(route('pockets.store'), ['name' => '', 'balance' => '-1'])
            ->assertSessionHasErrors(['name', 'balance']);

        $this->assertSame(0, Pocket::query()->count());
    }

    private function pocket(string $name, string $balance): Pocket
    {
        $this->post(route('pockets.store'), ['name' => $name, 'balance' => $balance])
            ->assertSessionHasNoErrors();

        return Pocket::query()->get()->firstWhere('name', $name);
    }

    /** $850.50 of the November 20th closing, not paid yet */
    private function unpaidSuper(): Purchase
    {
        $creditCard = CreditCard::factory()->for($this->user)->create([
            'closing_date' => 20,
            'due_date' => 9,
            'timezone' => 'America/Mexico_City',
        ]);

        return Purchase::factory()->for($creditCard)->create([
            'concept' => 'Super',
            'date' => '2026-11-10',
            'amount' => '850.50',
            'applied_on' => null,
            'installment_count' => null,
            'installment_amount' => null,
            'commission' => null,
        ]);
    }

    private function save(Purchase $purchase, string $amount): void
    {
        $this->put(route('savings.update', $purchase), [
            'closing_date' => '2026-11-20',
            'amount' => $amount,
        ])->assertSessionHasNoErrors();
    }
}
