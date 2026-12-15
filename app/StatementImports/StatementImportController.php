<?php

namespace App\StatementImports;

use App\CreditCards\BillingCycle;
use App\CreditCards\CreditCard;
use App\Http\Controllers\Controller;
use App\Purchases\InstallmentPlan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Imports a statement the person turned into CSV with their own AI
 * assistant: the PDF never comes here. The page parses and shows what was
 * pasted; this saves the rows they kept.
 */
class StatementImportController extends Controller
{
    public function create(CreditCard $creditCard): Response
    {
        $this->authorize('update', $creditCard);

        return Inertia::render('StatementImports/Create', [
            'creditCard' => $creditCard,
            // To mark what's already in the logbook: dates and amounts only,
            // the concepts aren't needed (nor decrypted)
            'existing' => [
                'purchases' => $creditCard->purchases()->toBase()
                    ->get(['date', 'applied_on', 'amount', 'installment_count'])
                    ->map(fn (object $purchase) => [
                        'date' => $purchase->date,
                        'applied_on' => $purchase->applied_on,
                        'amount' => (float) $purchase->amount,
                        'installment_count' => $purchase->installment_count,
                    ]),
                'adjustments' => $creditCard->adjustments()->toBase()
                    ->get(['date', 'amount'])
                    ->map(fn (object $adjustment) => [
                        'date' => $adjustment->date,
                        'amount' => (float) $adjustment->amount,
                    ]),
            ],
        ]);
    }

    public function store(StoreStatementImportRequest $request, CreditCard $creditCard): RedirectResponse
    {
        $validated = $request->validated();
        $statement = $request->statement();

        DB::transaction(function () use ($validated, $statement, $creditCard) {
            foreach ($validated['rows'] as $row) {
                $this->import($creditCard, $statement, $row);
            }

            if (isset($validated['to_avoid_interest'])) {
                $creditCard->bankStatements()->updateOrCreate(
                    ['closing_date' => $statement->closing->toDateString()],
                    ['to_avoid_interest' => $validated['to_avoid_interest']],
                );
            }
        });

        // The latest statement is the one reconciled
        return $statement->closing->eq($creditCard->billingCycle()->lastClosing())
            ? to_route('credit-cards.reconciliation.show', $creditCard)
            : to_route('credit-cards.show', $creditCard);
    }

    private function import(CreditCard $creditCard, ImportedStatement $statement, array $row): void
    {
        $date = BillingCycle::day($row['date']);
        $appliedOn = isset($row['applied_on']) ? BillingCycle::day($row['applied_on']) : null;

        match ($row['kind']) {
            'purchase', 'refund' => $creditCard->purchases()->create([
                'concept' => $row['concept'],
                'date' => $date->toDateString(),
                'applied_on' => $statement->appliedOn($date, $appliedOn)?->toDateString(),
                'amount' => $row['kind'] === 'refund' ? -abs((float) $row['amount']) : $row['amount'],
            ]),

            'installments' => $creditCard->purchases()->create([
                'concept' => $row['concept'],
                'date' => $date->toDateString(),
                'applied_on' => $statement->installmentsAppliedOn($date, (int) $row['installment_number'])?->toDateString(),
                'amount' => $row['amount'],
                'installment_count' => (int) $row['installment_count'],
                'installment_amount' => InstallmentPlan::installmentOrEven(
                    $row['installment_amount'] ?? null,
                    $row['amount'],
                    (int) $row['installment_count'],
                ),
            ]),

            // Interest, fees and their IVA aren't the person's purchases
            'fee' => $creditCard->adjustments()->create([
                'concept' => $row['concept'],
                'date' => ($statement->appliedOn($date, $appliedOn) ?? $appliedOn ?? $date)->toDateString(),
                'amount' => $row['amount'],
            ]),
        };
    }
}
