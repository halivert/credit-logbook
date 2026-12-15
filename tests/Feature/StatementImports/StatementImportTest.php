<?php

namespace Tests\Feature\StatementImports;

use App\CreditCards\CreditCard;
use App\Enums\Subscription;
use App\Models\User;
use App\Purchases\Purchase;
use App\Reconciliations\Adjustment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Closing on the 20th, due on the 9th, today is November 27th: the latest
 * statement closed November 20th, its period October 21st to 20th.
 */
class StatementImportTest extends TestCase
{
    use RefreshDatabase;

    private CreditCard $creditCard;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-27 12:00', 'America/Mexico_City'));

        $this->creditCard = CreditCard::factory()->create([
            'closing_date' => 20,
            'due_date' => 9,
            'limit' => '30000',
            'timezone' => 'America/Mexico_City',
        ]);
    }

    private function row(array $attributes = []): array
    {
        return [
            'kind' => 'purchase',
            'date' => '2026-11-10',
            'applied_on' => null,
            'concept' => 'AMAZON MX',
            'amount' => '1000.00',
            'installment_number' => null,
            'installment_count' => null,
            'installment_amount' => null,
            ...$attributes,
        ];
    }

    private function import(array $rows, string $closing = '2026-11-20', ?string $toAvoidInterest = null)
    {
        return $this->actingAs($this->creditCard->user)
            ->post(route('credit-cards.statement-import.store', $this->creditCard), [
                'closing_date' => $closing,
                'to_avoid_interest' => $toAvoidInterest,
                'rows' => $rows,
            ]);
    }

    #[Test]
    public function the_page_has_what_is_already_registered_to_mark_duplicates(): void
    {
        Purchase::factory()->for($this->creditCard)->create(['date' => '2026-11-10', 'amount' => '850.50', 'concept' => 'Médico']);

        $this->actingAs($this->creditCard->user)
            ->get(route('credit-cards.statement-import.create', $this->creditCard))
            ->assertOk()
            ->assertDontSee('Médico')
            ->assertInertia(fn (Assert $page) => $page
                ->component('StatementImports/Create')
                ->where('existing.purchases.0.date', '2026-11-10')
                ->where('existing.purchases.0.amount', 850.5)
                ->missing('existing.purchases.0.concept')
            );
    }

    #[Test]
    public function only_the_owner_imports_and_not_into_a_read_only_card(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('credit-cards.statement-import.create', $this->creditCard))
            ->assertNotFound();

        $this->actingAs(User::factory()->create())
            ->post(route('credit-cards.statement-import.store', $this->creditCard), [
                'closing_date' => '2026-11-20',
                'rows' => [$this->row()],
            ])
            ->assertNotFound();

        $user = User::factory()->create(['subscription' => Subscription::Free]);
        CreditCard::factory()->for($user)->count(2)->create(['created_at' => now()->subDay()]);
        $readOnly = CreditCard::factory()->for($user)->create();

        $this->actingAs($user)
            ->post(route('credit-cards.statement-import.store', $readOnly), [
                'closing_date' => '2026-11-20',
                'rows' => [$this->row()],
            ])
            ->assertForbidden();

        $this->assertSame(0, Purchase::count());
    }

    #[Test]
    public function it_imports_purchases_returns_and_bank_charges_and_reconciles(): void
    {
        $this->import([
            $this->row(),
            $this->row(['kind' => 'refund', 'concept' => 'DEVOLUCION AMAZON', 'amount' => '200.00', 'date' => '2026-11-12']),
            $this->row(['kind' => 'fee', 'concept' => 'IVA COMISION', 'amount' => '50.00', 'date' => '2026-11-20']),
            $this->row(['kind' => 'fee', 'concept' => 'BONIFICACION', 'amount' => '-20.00', 'date' => '2026-11-20']),
        ], toAvoidInterest: '830.00')
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('credit-cards.reconciliation.show', $this->creditCard));

        $this->assertEqualsCanonicalizing(
            ['1000.00', '-200.00'],
            $this->creditCard->purchases()->pluck('amount')->all(),
        );
        $this->assertSame('DEVOLUCION AMAZON', $this->creditCard->purchases()->where('amount', '<', 0)->first()->concept);
        $this->assertEqualsCanonicalizing(
            ['50.00', '-20.00'],
            $this->creditCard->adjustments()->pluck('amount')->all(),
        );
        $this->assertSame('2026-11-20', $this->creditCard->bankStatements()->first()->closing_date->toDateString());

        $this->actingAs($this->creditCard->user)
            ->get(route('credit-cards.show', $this->creditCard))
            ->assertInertia(fn (Assert $page) => $page
                ->where('creditCard.current_statement.bank_difference', 0)
            );
    }

    #[Test]
    public function what_the_statement_lists_from_before_its_period_is_applied_on_its_first_day(): void
    {
        $this->import([
            $this->row(['date' => '2026-10-18']),
            $this->row(['date' => '2026-10-17', 'applied_on' => '2026-10-24', 'amount' => '300.00']),
            $this->row(['kind' => 'fee', 'date' => '2026-10-15', 'amount' => '99.00']),
        ])->assertSessionHasNoErrors();

        $this->assertSame('2026-10-21', $this->creditCard->purchases()->where('amount', 1000)->first()->applied_on->toDateString());
        $this->assertSame('2026-10-24', $this->creditCard->purchases()->where('amount', 300)->first()->applied_on->toDateString());
        $this->assertSame('2026-10-21', Adjustment::first()->date->toDateString());
    }

    #[Test]
    public function installments_bill_the_number_the_statement_says(): void
    {
        $this->import([
            // Closings since: Aug 20, Sep 20, Oct 20, Nov 20 would be the
            // 4th; the bank started later and bills the 3rd
            $this->row(['kind' => 'installments', 'concept' => 'LIVERPOOL', 'date' => '2026-08-10', 'amount' => '6000.00',
                'installment_number' => 3, 'installment_count' => 12, 'installment_amount' => '500.00']),
            // Sep 20, Oct 20, Nov 20: the 3rd, as the bank says
            $this->row(['kind' => 'installments', 'concept' => 'COPPEL', 'date' => '2026-08-25', 'amount' => '1200.00',
                'installment_number' => 3, 'installment_count' => 6]),
        ])->assertSessionHasNoErrors();

        $liverpool = $this->creditCard->purchases()->where('amount', 6000)->first();
        $this->assertSame('2026-08-21', $liverpool->applied_on->toDateString());
        $this->assertSame(3, $liverpool->billed_installments);
        $this->assertSame(12, $liverpool->installment_count);

        $coppel = $this->creditCard->purchases()->where('amount', 1200)->first();
        $this->assertNull($coppel->applied_on);
        $this->assertSame(3, $coppel->billed_installments);
        // The even split when the statement doesn't say
        $this->assertSame(200.0, (float) $coppel->getRawOriginal('installment_amount'));
    }

    #[Test]
    public function an_installment_the_purchase_is_too_recent_for_is_rejected(): void
    {
        $this->import([
            $this->row(),
            $this->row(['kind' => 'installments', 'date' => '2026-10-25', 'amount' => '6000.00',
                'installment_number' => 3, 'installment_count' => 12]),
        ])->assertSessionHasErrors('rows.1.installment_number');

        $this->assertSame(0, Purchase::count());
    }

    #[Test]
    public function the_closing_must_be_one_of_the_card(): void
    {
        $this->import([$this->row(['date' => '2026-11-01'])], closing: '2026-11-05')->assertSessionHasErrors('closing_date');

        // Not closed yet
        $this->import([], closing: '2026-11-27')->assertSessionHasErrors('closing_date');

        $this->assertSame(0, Purchase::count());
    }

    #[Test]
    public function a_closing_the_bank_moved_a_few_days_is_the_cards(): void
    {
        $this->import([$this->row()], closing: '2026-11-23', toAvoidInterest: '1000.00')
            ->assertSessionHasNoErrors();

        $this->assertSame('2026-11-20', $this->creditCard->bankStatements()->first()->closing_date->toDateString());
    }

    #[Test]
    public function an_older_statement_goes_back_to_the_card(): void
    {
        $this->import([$this->row(['date' => '2026-10-01'])], closing: '2026-10-20')
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('credit-cards.show', $this->creditCard));
    }

    #[Test]
    public function rows_are_checked_like_the_purchase_form(): void
    {
        $this->import([
            $this->row(['amount' => '-100.00']),
            $this->row(['kind' => 'payment']),
            $this->row(['amount' => '10.555']),
            $this->row(['concept' => str_repeat('a', 256)]),
            $this->row(['date' => '2026-11-21']),
            $this->row(['kind' => 'installments', 'installment_number' => 13, 'installment_count' => 12]),
        ])->assertSessionHasErrors([
            'rows.1.kind',
            'rows.2.amount',
            'rows.3.concept',
            'rows.4.date',
            'rows.5.installment_number',
        ]);

        $this->import([$this->row(['amount' => '-100.00'])])->assertSessionHasErrors('rows.0.amount');

        $this->import(array_fill(0, 501, $this->row()))->assertSessionHasErrors('rows');

        $this->assertSame(0, Purchase::count());
    }

    #[Test]
    public function only_the_closing_can_be_imported(): void
    {
        $this->import([], toAvoidInterest: '0')->assertSessionHasNoErrors();

        $this->assertSame('0.00', $this->creditCard->bankStatements()->first()->to_avoid_interest);
    }
}
