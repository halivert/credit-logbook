<?php

namespace App\Savings;

use App\CreditCards\CreditCard;
use App\CreditCards\PeriodCharges;
use App\Models\User;
use App\Purchases\PurchaseShare;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Where someone's savings stand: what each card still charges and how much
 * of it is saved, and what's owed to the pockets.
 */
final class SavingsOverview
{
    /**
     * @param  Collection<int, array>  $cards  what each card still charges, whatever the closing
     * @param  array{charges: Collection, manual: Collection, history: Collection, total: float}  $replenish
     */
    private function __construct(
        public readonly Collection $cards,
        public readonly array $replenish,
    ) {}

    public static function of(User $user): self
    {
        return new self(self::cards($user), self::replenish($user));
    }

    /** What the cards still charge */
    public function chargedCents(): int
    {
        return self::totalCents($this->cards, 'amount');
    }

    public function savedCents(): int
    {
        return self::totalCents($this->cards, 'saved');
    }

    /** The installments among the charges */
    public function baseCents(): int
    {
        return self::totalCents($this->cards, 'amount', 'installment');
    }

    /** Left to pay of the closings owed: what comes out of the pockets next */
    public function toPayCents(): int
    {
        return $this->cards->sum(fn (array $card) => $card['owed'] ? Money::toCents($card['owed']['remaining']) : 0);
    }

    /** Already paid of the closings owed, on the cards paid from the pockets */
    public function paidCents(): int
    {
        return $this->cards->sum(fn (array $card) => $card['owed'] ? Money::toCents($card['owed']['paid']) : 0);
    }

    public function replenishCents(): int
    {
        return Money::toCents($this->replenish['total']);
    }

    /**
     * What the cards are missing, and what the pockets are: saving more for
     * the cards doesn't make up for what's owed to the pockets.
     */
    public function missingCents(): int
    {
        return max(0, $this->chargedCents() - $this->savedCents()) + $this->replenishCents();
    }

    /**
     * What the pockets should have: what's marked as saved, minus what
     * already went to the cards and what was taken and is still to put back.
     */
    public function expectedInPocketsCents(): int
    {
        return $this->savedCents() - $this->paidCents() - $this->replenishCents();
    }

    /**
     * Every card closes on its own day: what's still to pay, whatever the
     * closing.
     */
    private static function cards(User $user): Collection
    {
        $writable = $user->writableCreditCardIds();

        $periods = $user->creditCards()->orderBy('created_at')->get()->map(function (CreditCard $creditCard) {
            $statement = $creditCard->statement();
            $owed = $statement->remainingCents > 0;
            $firstMarked = PaidClosingCharges::firstMarked($creditCard);

            return [
                'creditCard' => $creditCard,
                'statement' => $statement,
                'owed' => $owed,
                'paid' => $firstMarked?->lte($statement->closing)
                    ? $statement->toAvoidInterestCents - $statement->remainingCents
                    : 0,
                // A paid closing has nothing left to save for
                'current' => $owed ? PeriodCharges::of($creditCard, $statement->closing) : collect(),
                'next' => PeriodCharges::of($creditCard, $statement->nextClosing),
            ];
        });

        $charges = $periods->flatMap(fn (array $period) => [...$period['current'], ...$period['next']]);
        $saved = self::savedByCharge($charges);
        $who = self::whoOwes($charges);

        return $periods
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
                    'paid' => Money::fromCents($period['paid']),
                ] : null,
                'next_closing_date' => $period['statement']->nextClosing->toDateString(),
                'charges' => self::withSaved($period['current'], $period['statement']->closing, $saved)
                    ->concat(self::withSaved($period['next'], $period['statement']->nextClosing, $saved))
                    ->map(fn (array $charge) => [...$charge, 'who' => $who->get($charge['purchase_id'])])
                    ->values(),
            ])
            ->values();
    }

    /**
     * Owed to the savings pockets: what paid closings charged that wasn't
     * saved, and what was taken from them without a card. What's put back
     * in full goes to the history, where it can still be unticked.
     */
    private static function replenish(User $user): array
    {
        $charges = PaidClosingCharges::of($user);

        $owedCharges = $charges->filter(fn (array $charge) => $charge['saved_cents'] < $charge['cents']);

        $manual = $user->replenishments()->orderBy('date')->get();
        $owedManual = $manual->whereNull('repaid_at');

        $cents = $owedCharges->sum(fn (array $charge) => $charge['cents'] - $charge['saved_cents'])
            + $owedManual->sum(fn (Replenishment $item) => Money::toCents($item->amount) - Money::toCents($item->repaid));

        $history = $charges
            ->filter(fn (array $charge) => $charge['replenished_at'] && $charge['saved_cents'] >= $charge['cents'])
            ->map(fn (array $charge) => [...self::replenishCharge($charge), 'repaid_at' => $charge['replenished_at']])
            ->concat($manual->whereNotNull('repaid_at')->map(fn (Replenishment $item) => [
                ...self::replenishManual($item),
                'repaid_at' => $item->repaid_at,
            ]))
            ->sortByDesc('repaid_at')
            ->map(fn (array $item) => [...$item, 'repaid_at' => $item['repaid_at']->toDateString()]);

        $who = self::whoOwes($owedCharges);

        return [
            'charges' => $owedCharges->map(fn (array $charge) => [
                ...self::replenishCharge($charge),
                'who' => $who->get($charge['purchase_id']),
            ])->values(),
            'manual' => $owedManual->map(fn (Replenishment $item) => self::replenishManual($item))->values(),
            'history' => $history->values(),
            'total' => Money::fromCents($cents),
        ];
    }

    private static function replenishCharge(array $charge): array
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

    private static function replenishManual(Replenishment $item): array
    {
        return [
            'id' => $item->id,
            'date' => $item->date->toDateString(),
            'concept' => $item->concept,
            'name' => $item->name,
            'amount' => $item->amount,
            'repaid' => $item->repaid,
        ];
    }

    /**
     * Who still owes their part of each purchase, to tell it on its charges.
     *
     * @return Collection<string, string> names by purchase id
     */
    private static function whoOwes(Collection $charges): Collection
    {
        return PurchaseShare::query()
            ->whereIn('purchase_id', $charges->pluck('purchase_id')->unique())
            ->whereColumn('paid', '<', 'amount')
            ->get()
            ->groupBy('purchase_id')
            ->map(fn (Collection $shares) => $shares->pluck('name')->sort(SORT_NATURAL | SORT_FLAG_CASE)->implode(', '));
    }

    /**
     * Saved cents by "purchase id|closing date".
     *
     * @return Collection<string, int>
     */
    private static function savedByCharge(Collection $charges): Collection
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
    private static function withSaved(Collection $charges, CarbonImmutable $closing, Collection $saved): Collection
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

    private static function totalCents(Collection $cards, string $key, ?string $kind = null): int
    {
        return $cards
            ->flatMap(fn (array $card) => $card['charges'])
            ->when($kind, fn (Collection $charges) => $charges->where('kind', $kind))
            ->sum(fn (array $charge) => Money::toCents($charge[$key]));
    }
}
