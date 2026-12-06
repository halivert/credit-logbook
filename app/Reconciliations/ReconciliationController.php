<?php

namespace App\Reconciliations;

use App\CreditCards\CreditCard;
use App\CreditCards\PeriodCharges;
use App\CreditCards\Statement;
use App\Http\Controllers\Controller;
use App\Purchases\Purchase;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Compares the latest closing with what the bank's statement says, lists
 * that period so a missing purchase is easy to spot, and records an
 * adjustment when the difference can't be found.
 */
class ReconciliationController extends Controller
{
    public function show(CreditCard $creditCard): Response
    {
        $this->authorize('view', $creditCard);

        $statement = $creditCard->statement();
        $bankStatement = $this->bankStatement($creditCard, $statement);
        $reconciliation = $bankStatement ? $this->reconciliation($statement, $bankStatement) : null;

        return Inertia::render('Reconciliations/Show', [
            'creditCard' => $creditCard,
            'readOnly' => $creditCard->isReadOnly(),
            'cardLimit' => auth()->user()->plan()->cardLimit(),
            'statement' => $statement->toArray(),
            'bankAmount' => $bankStatement?->to_avoid_interest,
            'reconciliation' => $reconciliation ? [
                'logbook' => Money::fromCents($reconciliation->logbookCents),
                'bank' => Money::fromCents($reconciliation->bankCents),
                'difference' => Money::fromCents($reconciliation->differenceCents()),
                'matched' => $reconciliation->isMatched(),
            ] : null,
            'lines' => $this->periodLines($creditCard, $statement),
            'adjustments' => $creditCard->adjustments()->orderByDesc('date')->get(),
        ]);
    }

    public function update(Request $request, CreditCard $creditCard): RedirectResponse
    {
        $this->authorize('update', $creditCard);

        $validated = $request->validate([
            'to_avoid_interest' => ['required', ...Money::rules('0')],
        ]);

        $creditCard->bankStatements()->updateOrCreate(
            ['closing_date' => $creditCard->statement()->closing->toDateString()],
            ['to_avoid_interest' => $validated['to_avoid_interest']],
        );

        return to_route('credit-cards.reconciliation.show', $creditCard);
    }

    /**
     * The adjustment is the current difference, calculated here: the client
     * can't choose its amount.
     */
    public function storeAdjustment(CreditCard $creditCard): RedirectResponse
    {
        $this->authorize('update', $creditCard);

        $statement = $creditCard->statement();
        $bankStatement = $this->bankStatement($creditCard, $statement);

        abort_unless($bankStatement, 422, 'Captura primero lo que dice tu estado de cuenta.');

        $difference = $this->reconciliation($statement, $bankStatement)->differenceCents();

        if ($difference !== 0) {
            $creditCard->adjustments()->create([
                'date' => $statement->closing->toDateString(),
                'amount' => Money::fromCents($difference),
                'concept' => 'Ajuste de conciliación',
            ]);
        }

        return to_route('credit-cards.reconciliation.show', $creditCard);
    }

    /**
     * A purchase the bank still had pending at the closing: it goes to the
     * next statement, applied the day after the closing. Corrected later
     * from the purchase's form if the bank applies it another day.
     */
    public function moveToNextPeriod(Purchase $purchase): RedirectResponse
    {
        $this->authorize('update', $purchase);

        $creditCard = $purchase->creditCard;
        $closing = $creditCard->statement()->closing;

        abort_unless(
            PeriodCharges::of($creditCard, $closing)
                ->where('kind', '!=', 'installment')
                ->contains('purchase_id', $purchase->id),
            422,
            'Esa compra no está en este corte.',
        );

        $nextDay = $closing->addDay()->toDateString();

        $purchase->update(['applied_on' => $nextDay]);

        // What was saved for it goes with it, unless the next closing already
        // has its own
        $next = $creditCard->billingCycle()->nextClosing($closing->addDay())->toDateString();

        if (! $purchase->savings()->where('closing_date', $next)->exists()) {
            $purchase->savings()
                ->where('closing_date', $closing->toDateString())
                ->update(['closing_date' => $next]);
        }

        return to_route('credit-cards.reconciliation.show', $creditCard);
    }

    public function destroyAdjustment(Adjustment $adjustment): RedirectResponse
    {
        $this->authorize('update', $adjustment->creditCard);

        $adjustment->delete();

        return to_route('credit-cards.reconciliation.show', $adjustment->creditCard);
    }

    private function bankStatement(CreditCard $creditCard, Statement $statement): ?BankStatement
    {
        return $creditCard->bankStatements()
            ->where('closing_date', $statement->closing->toDateString())
            ->first();
    }

    private function reconciliation(Statement $statement, BankStatement $bankStatement): Reconciliation
    {
        return Reconciliation::of(
            $statement,
            Money::toCents($bankStatement->getRawOriginal('to_avoid_interest')),
        );
    }

    /**
     * What the closed period had, newest first: purchases and
     * returns, the installments billed at its closing, adjustments and
     * payments.
     *
     * @return Collection<int, array{purchase_id: ?string, date: string, concept: string, amount: float, kind: string}>
     */
    private function periodLines(CreditCard $creditCard, Statement $statement): Collection
    {
        $closing = $statement->closing;
        $range = [PeriodCharges::periodStart($creditCard->billingCycle(), $closing)->toDateString(), $closing->toDateString()];

        $charges = PeriodCharges::of($creditCard, $closing)->map(fn (array $charge) => [
            // To move a purchase to the next statement; installments stay
            'purchase_id' => $charge['kind'] === 'installment' ? null : $charge['purchase_id'],
            'date' => $charge['date'],
            'concept' => $charge['concept'],
            'amount' => Money::fromCents($charge['cents']),
            'kind' => $charge['kind'],
        ]);

        $adjustments = $creditCard->adjustments()
            ->whereBetween('date', $range)
            ->get()
            ->map(fn (Adjustment $adjustment) => [
                'date' => $adjustment->date->toDateString(),
                'concept' => $adjustment->concept,
                'amount' => (float) $adjustment->amount,
                'kind' => 'adjustment',
                'purchase_id' => null,
            ]);

        $payments = $creditCard->payments()
            ->whereBetween('date', $range)
            ->get()
            ->map(fn ($payment) => [
                'date' => $payment->date->toDateString(),
                'concept' => 'Pago',
                'amount' => -(float) $payment->amount,
                'kind' => 'payment',
                'purchase_id' => null,
            ]);

        return $charges->concat($adjustments)->concat($payments)
            // Newest first: what didn't make it to the statement is most
            // likely among the latest
            ->sortByDesc('date')
            ->values();
    }
}
