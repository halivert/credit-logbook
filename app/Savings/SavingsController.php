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
        $writable = $request->user()->writableCreditCardIds();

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
                // Over the plan's limit: seen, not marked
                'read_only' => $writable !== null && ! $writable->contains($period['creditCard']->id),
                'owed' => $period['owed'] ? [
                    'closing_date' => $period['statement']->closing->toDateString(),
                    'due_date' => $period['statement']->due->toDateString(),
                    'to_avoid_interest' => Money::fromCents($period['statement']->toAvoidInterestCents),
                    'remaining' => Money::fromCents($period['statement']->remainingCents),
                ] : null,
                'next_closing_date' => $period['statement']->nextClosing->toDateString(),
                'charges' => $this->withSaved($period['current'], $period['statement']->closing, $saved)
                    ->concat($this->withSaved($period['next'], $period['statement']->nextClosing, $saved))
                    ->values(),
            ])
            ->values();

        $chargedCents = $this->totalCents($cards, 'amount');
        $savedCents = $this->totalCents($cards, 'saved');
        $replenish = $this->replenish($request->user());

        return Inertia::render('Savings/Index', [
            'replenish' => $replenish,
            // What the cards are missing, and what the pockets are
            'missing' => Money::fromCents(
                max(0, $chargedCents - $savedCents) + Money::toCents($replenish['total'])
            ),
            'pockets' => $request->user()->pockets()->orderBy('created_at')->get(['id', 'name', 'balance']),
            'cards' => $cards,
            'charged' => Money::fromCents($chargedCents),
            'saved' => Money::fromCents($savedCents),
            'base' => Money::fromCents($this->totalCents($cards, 'amount', 'installment')),
            'difference' => Money::fromCents($savedCents - $chargedCents),
            'cardLimit' => $request->user()->plan()->cardLimit(),
        ]);
    }

    /**
     * Saves $amount of what the purchase charges at the closing; 0 unmarks
     * it.
     */
    public function update(Request $request, Purchase $purchase): RedirectResponse
    {
        // A read-only card can't be marked either
        $this->authorize('update', $purchase);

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

        // Unmarked it stays at 0: the card keeps counting from its first
        // closing marked
        $purchase->savings()->updateOrCreate(
            ['closing_date' => $closing->toDateString()],
            [
                'amount' => Money::fromCents($cents),
                // The closing was paid without it: it's put back
                'replenished_at' => $cents > 0 && $closing->lte(PaidClosingCharges::lastPaid($creditCard)) ? now() : null,
            ],
        );

        return back();
    }

    /**
     * Owed to the savings pockets: what paid closings charged that wasn't
     * saved, and what was taken from them without a card. What's put back
     * in full goes to the history, where it can still be unticked.
     */
    private function replenish(User $user): array
    {
        $charges = PaidClosingCharges::of($user);

        $owedCharges = $charges->filter(fn (array $charge) => $charge['saved_cents'] < $charge['cents']);

        $manual = $user->replenishments()->orderBy('date')->get();
        $owedManual = $manual->whereNull('repaid_at');

        $cents = $owedCharges->sum(fn (array $charge) => $charge['cents'] - $charge['saved_cents'])
            + $owedManual->sum(fn (Replenishment $item) => Money::toCents($item->amount) - Money::toCents($item->repaid));

        $history = $charges
            ->filter(fn (array $charge) => $charge['replenished_at'] && $charge['saved_cents'] >= $charge['cents'])
            ->map(fn (array $charge) => [...$this->replenishCharge($charge), 'repaid_at' => $charge['replenished_at']])
            ->concat($manual->whereNotNull('repaid_at')->map(fn (Replenishment $item) => [
                ...$this->replenishManual($item),
                'repaid_at' => $item->repaid_at,
            ]))
            ->sortByDesc('repaid_at')
            ->map(fn (array $item) => [...$item, 'repaid_at' => $item['repaid_at']->toDateString()]);

        return [
            'charges' => $owedCharges->map(fn (array $charge) => $this->replenishCharge($charge))->values(),
            'manual' => $owedManual->map(fn (Replenishment $item) => $this->replenishManual($item))->values(),
            'history' => $history->values(),
            'total' => Money::fromCents($cents),
        ];
    }

    private function replenishCharge(array $charge): array
    {
        return [
            'purchase_id' => $charge['purchase_id'],
            'closing_date' => $charge['closing_date'],
            'date' => $charge['date'],
            'concept' => $charge['concept'],
            'kind' => $charge['kind'],
            'card_name' => $charge['card_name'],
            'read_only' => $charge['read_only'],
            'amount' => Money::fromCents($charge['cents']),
            'saved' => Money::fromCents($charge['saved_cents']),
        ];
    }

    private function replenishManual(Replenishment $item): array
    {
        return [
            'id' => $item->id,
            'date' => $item->date->toDateString(),
            'concept' => $item->concept,
            'amount' => $item->amount,
            'repaid' => $item->repaid,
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
