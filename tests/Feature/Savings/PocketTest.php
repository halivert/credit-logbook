<?php

namespace Tests\Feature\Savings;

use App\CreditCards\CreditCard;
use App\Models\User;
use App\Purchases\Purchase;
use App\Savings\Pocket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PocketTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();

        $this->actingAs($this->user);
    }

    #[Test]
    public function a_pocket_is_added_with_how_much_it_has(): void
    {
        $this->post(route('pockets.store'), ['name' => 'Vere', 'balance' => '8000'])
            ->assertSessionHasNoErrors();
        $this->post(route('pockets.store'), ['name' => 'Halí', 'balance' => '2000.50']);

        $this->get(route('savings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('pockets.0.name', 'Vere')
                ->where('pockets.0.balance', '8000.00')
                ->where('pockets.1.balance', '2000.50'));
    }

    #[Test]
    public function its_balance_is_updated_from_the_bank(): void
    {
        $pocket = Pocket::factory()->for($this->user)->create(['name' => 'Vere', 'balance' => '8000']);

        $this->put(route('pockets.update', $pocket), ['name' => 'Vere', 'balance' => '6500'])
            ->assertSessionHasNoErrors();

        $this->assertSame('6500.00', $pocket->fresh()->balance);
    }

    #[Test]
    public function it_needs_a_name_and_a_balance_not_below_zero(): void
    {
        $this->post(route('pockets.store'), ['name' => '', 'balance' => '-1'])
            ->assertSessionHasErrors(['name', 'balance']);

        $this->assertSame(0, Pocket::query()->count());
    }

    #[Test]
    public function it_is_deleted(): void
    {
        $pocket = Pocket::factory()->for($this->user)->create();

        $this->delete(route('pockets.destroy', $pocket))->assertRedirect();

        $this->assertModelMissing($pocket);
    }

    #[Test]
    public function nobody_touches_someone_elses(): void
    {
        $pocket = Pocket::factory()->create(['balance' => '100']);

        $this->put(route('pockets.update', $pocket), ['name' => 'Mío', 'balance' => '0'])->assertNotFound();
        $this->delete(route('pockets.destroy', $pocket))->assertNotFound();

        $this->assertSame('100.00', $pocket->fresh()->balance);
        $this->get(route('savings.index'))
            ->assertInertia(fn (Assert $page) => $page->where('pockets', []));
    }

    #[Test]
    public function it_says_how_much_is_left_to_pay_of_the_closing_owed(): void
    {
        $this->travelTo(Carbon::parse('2026-11-27 12:00', 'America/Mexico_City'));

        $creditCard = CreditCard::factory()->for($this->user)->create([
            'closing_date' => 20,
            'due_date' => 9,
            'timezone' => 'America/Mexico_City',
        ]);
        Purchase::factory()->for($creditCard)->create([
            'date' => '2026-11-10',
            'amount' => '850.50',
            'applied_on' => null,
            'installment_count' => null,
            'installment_amount' => null,
            'commission' => null,
        ]);

        $this->get(route('savings.index'))
            ->assertInertia(fn (Assert $page) => $page->where('cards.0.owed.remaining', 850.5));
    }
}
