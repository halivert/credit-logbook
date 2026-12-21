<?php

namespace App\Savings;

use App\Purchases\Purchase;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * What others still owe of the purchases they pay part of: their part of
 * each charge Guardado has pending, still to save for a card or to put
 * back in the pockets, that isn't saved yet.
 *
 * - Their part of a charge is in proportion to their share of the purchase:
 *   of an installment, that part of the installment.
 * - What's saved of a charge covers the others first and the card holder
 *   last: it's usually their money coming in.
 * - Future installments aren't owed until a closing charges them, as in
 *   Guardado.
 */
final class OwedByPeople
{
    /**
     * @return Collection<int, array{name: string, amount: float, charges: Collection}>
     */
    public static function of(SavingsOverview $overview): Collection
    {
        $charges = $overview->cards
            ->flatMap(fn (array $card) => collect($card['charges'])
                ->map(fn (array $charge) => [...$charge, 'card_name' => $card['name']]))
            ->concat($overview->replenish['charges'])
            ->filter(fn (array $charge) => $charge['amount'] > $charge['saved']);

        $purchases = Purchase::query()
            ->whereIn('id', $charges->pluck('purchase_id')->unique())
            ->whereHas('shares')
            ->with('shares')
            ->get()
            ->keyBy('id');

        return $charges
            ->filter(fn (array $charge) => $purchases->has($charge['purchase_id']))
            ->flatMap(fn (array $charge) => self::owedOf($charge, $purchases->get($charge['purchase_id'])))
            ->groupBy(fn (array $owed) => mb_strtolower($owed['name']))
            ->map(fn (Collection $owed) => [
                'name' => $owed->first()['name'],
                'amount' => Money::fromCents($owed->sum('cents')),
                'charges' => $owed->map(fn (array $item) => [
                    'purchase_id' => $item['charge']['purchase_id'],
                    'closing_date' => $item['charge']['closing_date'],
                    'concept' => $item['charge']['concept'],
                    'card_name' => $item['charge']['card_name'],
                    'amount' => Money::fromCents($item['cents']),
                ])->values(),
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /**
     * @return list<array{name: string, cents: int, charge: array}>
     */
    private static function owedOf(array $charge, Purchase $purchase): array
    {
        $chargeCents = Money::toCents($charge['amount']);
        $purchaseCents = Money::toCents($purchase->getRawOriginal('amount'));
        $savedCents = Money::toCents($charge['saved']);
        $owed = [];

        foreach ($purchase->shares as $share) {
            $partCents = intdiv($chargeCents * Money::toCents($share->getRawOriginal('amount')) + intdiv($purchaseCents, 2), $purchaseCents);
            $covered = min($partCents, $savedCents);
            $savedCents -= $covered;

            if ($partCents > $covered) {
                $owed[] = ['name' => $share->name, 'cents' => $partCents - $covered, 'charge' => $charge];
            }
        }

        return $owed;
    }
}
