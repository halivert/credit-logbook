<?php

namespace Tests\Feature\Purchases;

use App\CreditCards\CreditCard;
use App\Purchases\Purchase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Who else pays part of a purchase: what isn't given to anyone is the card
 * holder's.
 */
class PurchaseSharesTest extends TestCase
{
    use RefreshDatabase;

    private CreditCard $creditCard;

    protected function setUp(): void
    {
        parent::setUp();

        $this->creditCard = CreditCard::factory()->create();

        $this->actingAs($this->creditCard->user);
    }

    private function store(array $attributes = [])
    {
        return $this->post(route('credit-cards.purchases.store', $this->creditCard), [
            'is_installment_purchase' => false,
            'is_refund' => false,
            'concept' => 'Cena',
            'date' => today()->toDateString(),
            'amount' => '1000',
            ...$attributes,
        ]);
    }

    private function purchaseWithShares(array $shares): Purchase
    {
        $purchase = Purchase::factory()->for($this->creditCard)->create([
            'amount' => '1000',
            'installment_count' => null,
            'installment_amount' => null,
        ]);
        $purchase->shares()->createMany($shares);

        return $purchase;
    }

    private function update(Purchase $purchase, array $attributes = [])
    {
        return $this->patch(route('purchases.update', $purchase), [
            'concept' => 'Cena',
            'date' => today()->toDateString(),
            'amount' => '1000',
            ...$attributes,
        ]);
    }

    #[Test]
    public function a_purchase_is_registered_with_who_else_pays_part_of_it(): void
    {
        $this->store(['shares' => [
            ['name' => 'Ana', 'amount' => '400'],
            ['name' => 'Beto', 'amount' => '250.50'],
        ]])->assertSessionHasNoErrors();

        $shares = $this->creditCard->purchases()->sole()->shares()->get();

        $this->assertSame(['Ana', 'Beto'], $shares->pluck('name')->sort()->values()->all());
        $this->assertSame('650.50', number_format($shares->sum('amount'), 2, '.', ''));
    }

    #[Test]
    public function together_they_do_not_pay_more_than_the_purchase(): void
    {
        $this->store(['shares' => [
            ['name' => 'Ana', 'amount' => '600'],
            ['name' => 'Beto', 'amount' => '400.01'],
        ]])->assertSessionHasErrors('shares');

        $this->assertDatabaseCount('purchases', 0);
    }

    #[Test]
    public function each_person_needs_a_name_and_an_amount_once(): void
    {
        $this->store(['shares' => [
            ['name' => '', 'amount' => '100'],
            ['name' => 'Ana', 'amount' => '0'],
            ['name' => 'Beto', 'amount' => '10'],
            ['name' => 'beto', 'amount' => '10'],
        ]])->assertSessionHasErrors(['shares.0.name', 'shares.1.amount', 'shares.2.name', 'shares.3.name']);
    }

    #[Test]
    public function returns_are_not_shared(): void
    {
        $this->store(['is_refund' => true, 'shares' => [['name' => 'Ana', 'amount' => '100']]])
            ->assertSessionHasErrors('shares');
    }

    #[Test]
    public function editing_it_replaces_who_pays(): void
    {
        $purchase = $this->purchaseWithShares([['name' => 'Ana', 'amount' => '400']]);

        $this->update($purchase, ['shares' => [['name' => 'Beto', 'amount' => '300']]])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame(['Beto'], $purchase->shares()->get()->pluck('name')->all());

        $this->update($purchase, ['shares' => []])->assertSessionHasNoErrors();

        $this->assertSame(0, $purchase->shares()->count());
    }

    #[Test]
    public function lowering_the_amount_below_the_shares_is_refused(): void
    {
        $purchase = $this->purchaseWithShares([['name' => 'Ana', 'amount' => '400']]);

        $this->update($purchase, ['amount' => '300', 'shares' => [['name' => 'Ana', 'amount' => '400']]])
            ->assertSessionHasErrors('shares');
    }

    #[Test]
    public function the_edit_form_has_who_pays_and_the_names_already_used(): void
    {
        $purchase = $this->purchaseWithShares([['name' => 'Ana', 'amount' => '400']]);
        $this->purchaseWithShares([['name' => 'Beto', 'amount' => '100'], ['name' => 'ana', 'amount' => '100']]);

        // Someone else's names aren't suggested
        Purchase::factory()->create()->shares()->create(['name' => 'Carla', 'amount' => '1']);

        $this->get(route('purchases.edit', $purchase))
            ->assertInertia(fn (Assert $page) => $page
                ->where('purchase.shares.0.name', 'Ana')
                ->where('purchase.shares.0.amount', '400.00')
                ->where('shareNames', fn ($names) => count($names) === 2 && in_array('Beto', $names->all())));

        $this->get(route('credit-cards.purchases.create', $this->creditCard))
            ->assertInertia(fn (Assert $page) => $page->has('shareNames', 2));
    }

    #[Test]
    public function names_are_stored_encrypted(): void
    {
        $purchase = $this->purchaseWithShares([['name' => 'Chinita', 'amount' => '400']]);

        $this->assertStringNotContainsString('Chinita', DB::table('purchase_shares')->value('name'));
        $this->assertSame('Chinita', $purchase->shares()->sole()->name);
    }

    #[Test]
    public function who_stays_keeps_what_they_paid(): void
    {
        $purchase = $this->purchaseWithShares([['name' => 'Ana', 'amount' => '400'], ['name' => 'Beto', 'amount' => '100']]);
        [$ana, $beto] = [$purchase->shares()->get()->firstWhere('name', 'Ana'), $purchase->shares()->get()->firstWhere('name', 'Beto')];
        $ana->update(['paid' => '150']);

        $this->update($purchase, ['shares' => [
            ['id' => $ana->id, 'name' => 'Ana', 'amount' => '500'],
            ['name' => 'Carla', 'amount' => '100'],
        ]])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame('500.00', $ana->fresh()->amount);
        $this->assertSame('150.00', $ana->fresh()->paid);
        $this->assertModelMissing($beto);
        $this->assertSame(2, $purchase->shares()->count());
    }

    #[Test]
    public function a_part_is_not_lowered_below_what_was_paid(): void
    {
        $purchase = $this->purchaseWithShares([['name' => 'Ana', 'amount' => '400']]);
        $ana = $purchase->shares()->sole();
        $ana->update(['paid' => '150']);

        $this->update($purchase, ['shares' => [['id' => $ana->id, 'name' => 'Ana', 'amount' => '149.99']]])
            ->assertSessionHasErrors('shares.0.amount');
    }

    #[Test]
    public function a_part_of_another_purchase_is_not_taken(): void
    {
        $purchase = $this->purchaseWithShares([['name' => 'Ana', 'amount' => '400']]);
        $other = $this->purchaseWithShares([['name' => 'Beto', 'amount' => '100']])->shares()->sole();

        $this->update($purchase, ['shares' => [['id' => $other->id, 'name' => 'Beto', 'amount' => '100']]])
            ->assertSessionHasErrors('shares.0.name');

        $this->assertSame('Beto', $other->fresh()->name);
        $this->assertSame(1, $purchase->shares()->count());
    }
}
