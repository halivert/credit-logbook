<?php

namespace App\Savings;

use App\CreditCards\BillingCycle;
use App\CreditCards\CreditCard;
use App\CreditCards\PeriodCharges;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Purchases\Purchase;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Money set aside in savings pockets to pay the cards: each charge still
 * to pay is marked as saved, all of it or part, and the total says how much
 * is missing or left over.
 */
class SavingsController extends Controller
{
    public function index(Request $request): Response
    {
        $creditCards = $request->user()->creditCards()->orderBy('created_at')->get();

        $periods = $creditCards->map(function (CreditCard $creditCard) {
            $statement = $creditCard->statement();
            $owed = $statement->remainingCents > 0;

            return [
                'creditCard' => $creditCard,
                'statement' => $statement,
                'owed' => $owed,
                // A paid closing has nothing left to save for
                'current' => $owed ? PeriodCharges::of($creditCard, $statement->closing) : collect(),
                'next' => PeriodCharges::of($creditCard, $statement->nextClosing),
            ];
        });

        $saved = $this->savedCents($periods->flatMap(fn (array $period) => [
            ...$period['current'], ...$period['next'],
        ]));

        // Every card closes on its own day: what's still to pay, whatever
        // the closing
        $cards = $periods
            ->filter(fn (array $period) => $period['owed'] || $period['next']->isNotEmpty())
            ->map(fn (array $period) => [
                'id' => $period['creditCard']->id,
                'name' => $period['creditCard']->name,
                'owed' => $period['owed'] ? [
                    'closing_date' => $period['statement']->closing->toDateString(),
                    'due_date' => $period['statement']->due->toDateString(),
                    'to_avoid_interest' => Money::fromCents($period['statement']->toAvoidInterestCents),
                ] : null,
                'next_closing_date' => $period['statement']->nextClosing->toDateString(),
                'charges' => $this->withSaved($period['current'], $period['statement']->closing, $saved)
                    ->concat($this->withSaved($period['next'], $period['statement']->nextClosing, $saved))
                    ->values(),
            ])
            ->values();

        $chargedCents = $this->totalCents($cards, 'amount');
        $savedCents = $this->totalCents($cards, 'saved');

        return Inertia::render('Savings/Index', [
            'replenish' => $this->replenish($request->user()),
            'cards' => $cards,
            'charged' => Money::fromCents($chargedCents),
            'saved' => Money::fromCents($savedCents),
            'base' => Money::fromCents($this->totalCents($cards, 'amount', 'installment')),
            'difference' => Money::fromCents($savedCents - $chargedCents),
        ]);
    }

    /**
     * Saves $amount of what the purchase charges at the closing; 0 unmarks
     * it.
     */
    public function update(Request $request, Purchase $purchase): RedirectResponse
    {
        $this->authorize('view', $purchase);

        $validated = $request->validate([
            'closing_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', ...Money::rules('0')],
        ]);

        $creditCard = $purchase->creditCard;
        $closing = BillingCycle::day($validated['closing_date']);

        $charge = $creditCard->billingCycle()->lastClosing($closing)->equalTo($closing)
            ? PeriodCharges::of($creditCard, $closing)->firstWhere('purchase_id', $purchase->id)
            : null;

        if (! $charge || $charge['cents'] <= 0) {
            throw ValidationException::withMessages([
                'closing_date' => 'Esa compra no tiene un cargo en ese corte.',
            ]);
        }

        $cents = Money::toCents($validated['amount']);

        if ($cents > $charge['cents']) {
            throw ValidationException::withMessages([
                'amount' => 'No puede ser más de lo que se cobra: '.number_format($charge['cents'] / 100, 2).'.',
            ]);
        }

        if ($cents === 0) {
            $purchase->savings()->whereDate('closing_date', $closing)->delete();
        } else {
            $purchase->savings()->updateOrCreate(
                ['closing_date' => $closing->toDateString()],
                ['amount' => Money::fromCents($cents)],
            );
        }

        return back();
    }

    /**
     * Owed to the savings pockets: what past closings charged that wasn't
     * saved, and what was taken from them without a card.
     */
    private function replenish(User $user): array
    {
        $charges = UnsavedCharges::of($user)->map(fn (array $charge) => [
            'purchase_id' => $charge['purchase_id'],
            'closing_date' => $charge['closing_date'],
            'date' => $charge['date'],
            'concept' => $charge['concept'],
            'kind' => $charge['kind'],
            'card_name' => $charge['card_name'],
            'amount' => Money::fromCents($charge['cents']),
            'saved' => Money::fromCents($charge['saved_cents']),
        ]);

        $manual = $user->replenishments()
            ->whereColumn('repaid', '<', 'amount')
            ->orderBy('date')
            ->get()
            ->map(fn (Replenishment $replenishment) => [
                'id' => $replenishment->id,
                'date' => $replenishment->date->toDateString(),
                'concept' => $replenishment->concept,
                'amount' => $replenishment->amount,
                'repaid' => $replenishment->repaid,
            ]);

        $cents = $charges->sum(fn (array $charge) => Money::toCents($charge['amount']) - Money::toCents($charge['saved']))
            + $manual->sum(fn (array $item) => Money::toCents($item['amount']) - Money::toCents($item['repaid']));

        return [
            'charges' => $charges->values(),
            'manual' => $manual->values(),
            'total' => Money::fromCents($cents),
        ];
    }

    /**
     * Saved cents by "purchase id|closing date".
     *
     * @return Collection<string, int>
     */
    private function savedCents(Collection $charges): Collection
    {
        return Saving::query()
            ->whereIn('purchase_id', $charges->pluck('purchase_id')->unique())
            ->get()
            ->mapWithKeys(fn (Saving $saving) => [
                "{$saving->purchase_id}|{$saving->closing_date->toDateString()}" => Money::toCents($saving->amount),
            ]);
    }

    /**
     * Refunds lower what's owed and can't be saved. What's saved never
     * counts for more than the charge, in case the purchase changed later.
     */
    private function withSaved(Collection $charges, CarbonImmutable $closing, Collection $saved): Collection
    {
        return $charges->map(fn (array $charge) => [
            'purchase_id' => $charge['purchase_id'],
            'closing_date' => $closing->toDateString(),
            'date' => $charge['date'],
            'concept' => $charge['concept'],
            'kind' => $charge['kind'],
            'amount' => Money::fromCents($charge['cents']),
            'saved' => Money::fromCents($charge['cents'] > 0
                ? min($charge['cents'], $saved->get("{$charge['purchase_id']}|{$closing->toDateString()}", 0))
                : 0),
        ]);
    }

    private function totalCents(Collection $cards, string $key, ?string $kind = null): int
    {
        return $cards
            ->flatMap(fn (array $card) => $card['charges'])
            ->when($kind, fn (Collection $charges) => $charges->where('kind', $kind))
            ->sum(fn (array $charge) => Money::toCents($charge[$key]));
    }
}
