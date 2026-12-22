<?php

namespace Tests\Feature\Savings;

use App\CreditCards\CreditCard;
use App\Purchases\Purchase;
use App\Purchases\PurchaseShare;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Who pays part of the purchases owes all of it from the start, less what
 * they paid, like a row per person crossed out as they pay.
 *
 * - Micheladas: $1,000, Ana and Beto $250 each
 * - Lavadora: 12 × $100, Emergencia pays $600
 */
class OwedByPeopleTest extends TestCase
{
    use RefreshDatabase;

    private CreditCard $creditCard;

    private PurchaseShare $ana;

    private PurchaseShare $beto;

    protected function setUp(): void
    {
        parent::setUp();

        $this->creditCard = CreditCard::factory()->create(['name' => 'Oro']);

        $micheladas = $this->purchase(['concept' => 'Micheladas', 'date' => '2026-11-10', 'amount' => '1000']);
        $this->ana = $micheladas->shares()->create(['name' => 'Ana', 'amount' => '250']);
        $this->beto = $micheladas->shares()->create(['name' => 'Beto', 'amount' => '250']);

        $this->purchase([
            'concept' => 'Lavadora',
            'date' => '2026-09-15',
            'amount' => '1200',
            'installment_count' => 12,
            'installment_amount' => '100',
        ])->shares()->create(['name' => 'Emergencia', 'amount' => '600']);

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
        $this->get(route('savings.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where(
                'whoPays.people',
                fn ($people) => collect($people)->mapWithKeys(fn ($person) => [$person['name'] => (float) $person['owed']])->all() === $expected,
            ));
    }

    #[Test]
    public function each_one_owes_their_whole_part_from_the_start(): void
    {
        $this->get(route('savings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('whoPays.people.0.name', 'Ana')
                ->where('whoPays.people.0.shares.0.concept', 'Micheladas')
                ->where('whoPays.people.0.shares.0.card_name', 'Oro')
                ->where('whoPays.paid', []));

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

        $this->get(route('savings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('whoPays.paid.0.name', 'Beto')
                ->where('whoPays.paid.0.paid', 250));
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

        $this->get(route('savings.index'))
            ->assertInertia(fn (Assert $page) => $page->where('whoPays.people.0.shares.0.read_only', true));
    }

    #[Test]
    public function nobody_sees_nor_marks_someone_elses(): void
    {
        $this->actingAs(CreditCard::factory()->create()->user);

        $this->pay($this->beto, '10')->assertNotFound();
        $this->assertOwed([]);
    }
}
