<?php

namespace Tests\Feature\Security;

use App\CreditCards\CreditCard;
use App\Models\User;
use App\Purchases\Purchase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Props travel in the page's HTML: models sent whole mustn't carry the
 * account with them.
 */
class PagePropsTest extends TestCase
{
    use RefreshDatabase;

    public function test_data_pages_dont_carry_the_account(): void
    {
        $user = User::factory()->create();
        $card = CreditCard::factory()->for($user)->create();
        $purchase = Purchase::factory()->for($card)->create();
        $user->pockets()->create(['name' => 'Nómina', 'balance' => '100.00']);
        $user->replenishments()->create(['date' => '2026-12-01', 'concept' => 'Súper', 'amount' => '50.00']);

        foreach ([
            route('credit-cards.show', $card),
            route('credit-cards.edit', $card),
            route('credit-cards.reconciliation.show', $card),
            route('credit-cards.payments.create', $card),
            route('credit-cards.purchases.create', $card),
            route('purchases.edit', $purchase),
            route('savings.index'),
            route('dispersion.index'),
        ] as $url) {
            $html = $this->actingAs($user)->get($url)->assertOk()->getContent();

            // Only the shared whitelist has it, once
            $this->assertSame(1, substr_count($html, $user->email), $url);
            $this->assertStringNotContainsString('two_factor_confirmed_at', $html, $url);
            $this->assertStringNotContainsString('subscription', $html, $url);
        }
    }
}
