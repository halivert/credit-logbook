<?php

namespace App\Savings;

use App\CreditCards\CreditCard;
use App\CreditCards\PeriodCharges;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Charges of closings already past that weren't saved in full: the card
 * got paid anyway, so what's missing is owed to the savings pockets.
 *
 * Counted from the first closing anything was marked as saved, so the
 * purchases from before using it don't all show up.
 */
final class UnsavedCharges
{
    /**
     * @return Collection<int, array{purchase_id: string, closing_date: string, date: string, concept: string, kind: string, card_name: string, cents: int, saved_cents: int}>
     */
    public static function of(User $user): Collection
    {
        $first = Saving::query()
            ->whereHas('purchase.creditCard', fn ($query) => $query->whereBelongsTo($user))
            ->min('closing_date');

        if (! $first) {
            return collect();
        }

        $from = CarbonImmutable::parse($first)->startOfDay();

        return $user->creditCards()->orderBy('created_at')->get()
            ->flatMap(fn (CreditCard $creditCard) => self::ofCard($creditCard, $from))
            ->values();
    }

    private static function ofCard(CreditCard $creditCard, CarbonImmutable $from): Collection
    {
        $cycle = $creditCard->billingCycle();
        $statement = $creditCard->statement();

        // The latest closing is past once it's paid; until then it's what
        // the card shows as owed
        $last = $statement->remainingCents > 0
            ? $cycle->lastClosing($statement->closing->subDay())
            : $statement->closing;

        $closings = [];

        for ($closing = $cycle->nextClosing($from); $closing->lte($last); $closing = $cycle->nextClosing($closing->addDay())) {
            $closings[] = $closing;
        }

        if (! $closings) {
            return collect();
        }

        $charges = collect($closings)->flatMap(fn (CarbonImmutable $closing) => PeriodCharges::of($creditCard, $closing)
            ->where('cents', '>', 0)
            ->map(fn (array $charge) => [...$charge, 'closing_date' => $closing->toDateString()]));

        $saved = Saving::query()
            ->whereIn('purchase_id', $charges->pluck('purchase_id')->unique())
            ->get()
            ->mapWithKeys(fn (Saving $saving) => [
                "{$saving->purchase_id}|{$saving->closing_date->toDateString()}" => Money::toCents($saving->amount),
            ]);

        return $charges
            ->map(fn (array $charge) => [
                'purchase_id' => $charge['purchase_id'],
                'closing_date' => $charge['closing_date'],
                'date' => $charge['date'],
                'concept' => $charge['concept'],
                'kind' => $charge['kind'],
                'card_name' => $creditCard->name,
                'cents' => $charge['cents'],
                'saved_cents' => min($charge['cents'], $saved->get("{$charge['purchase_id']}|{$charge['closing_date']}", 0)),
            ])
            ->filter(fn (array $charge) => $charge['saved_cents'] < $charge['cents']);
    }
}
