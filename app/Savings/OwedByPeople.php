<?php

namespace App\Savings;

use App\Models\User;
use App\Purchases\PurchaseShare;
use App\Purchases\ShareAllocation;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * Who pays part of the purchases and how much they still owe: their whole
 * part from the start, less what they paid, like a row per person crossed
 * out as they pay. What was taken from the pockets for someone counts as
 * theirs too, put back as they pay it. Who pays all of a purchase in
 * installments owes each one as it comes, until it's saved in Guardado. Names written differently ("Ana",
 * "ana") are one.
 *
 * What has no name (the default) has no balance of its own: it's the part
 * nobody was given of what Guardado still has to save. What's saved of a
 * charge covers first what the others paid of it: it's their money.
 */
final class OwedByPeople
{
    /** How many paid in full are kept to untick by mistake */
    private const HISTORY = 20;

    /**
     * @return array{people: Collection, paid: Collection, unassigned: float}
     */
    public static function of(User $user, SavingsOverview $overview): array
    {
        $writable = $user->writableCreditCardIds();

        [$monthly, $shares] = PurchaseShare::query()
            ->whereHas('purchase.creditCard', fn ($query) => $query->whereBelongsTo($user))
            ->with('purchase.creditCard', 'purchase.shares')
            ->get()
            ->partition(fn (PurchaseShare $share) => $share->purchase->installmentPlan()
                && $share->purchase->onlyPayer()?->is($share));

        $rows = $shares
            ->map(fn (PurchaseShare $share) => [
                'id' => $share->id,
                'kind' => 'share',
                'closing_date' => null,
                'name' => $share->name,
                'concept' => $share->purchase->concept,
                'date' => $share->purchase->date->toDateString(),
                'card_name' => $share->purchase->creditCard->name,
                'read_only' => $writable !== null && ! $writable->contains($share->purchase->credit_card_id),
                'amount' => (float) $share->amount,
                'paid' => (float) $share->paid,
                'updated_at' => $share->updated_at,
            ])
            ->concat($user->replenishments()->whereNotNull('name')->get()->map(fn (Replenishment $item) => [
                'id' => $item->id,
                'kind' => 'replenishment',
                'closing_date' => null,
                'name' => $item->name,
                'concept' => $item->concept,
                'date' => $item->date->toDateString(),
                'card_name' => null,
                'read_only' => false,
                'amount' => (float) $item->amount,
                'paid' => (float) $item->repaid,
                'updated_at' => $item->updated_at,
            ]))
            ->concat(self::installments($monthly, $overview));

        [$owed, $paid] = $rows->partition(fn (array $share) => Money::toCents($share['paid']) < Money::toCents($share['amount']));

        return [
            'people' => $owed
                ->sortBy('date')
                ->groupBy(fn (array $share) => mb_strtolower($share['name']))
                ->map(fn (Collection $shares) => [
                    'name' => $shares->first()['name'],
                    'owed' => Money::fromCents($shares->sum(
                        fn (array $share) => Money::toCents($share['amount']) - Money::toCents($share['paid'])
                    )),
                    'shares' => $shares->map(fn (array $share) => self::row($share))->values(),
                ])
                ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
                ->values(),
            'paid' => $paid
                ->sortByDesc('updated_at')
                ->take(self::HISTORY)
                ->map(fn (array $share) => self::row($share))
                ->values(),
            'unassigned' => Money::fromCents(self::unassignedCents($overview)),
        ];
    }

    /**
     * Of each charge not saved in full, the part of the purchase nobody was
     * given (all of it when nobody was), less what's saved there beyond
     * what the others already paid of it.
     */
    private static function unassignedCents(SavingsOverview $overview): int
    {
        $charges = $overview->cards
            ->flatMap(fn (array $card) => $card['charges'])
            ->filter(fn (array $charge) => $charge['amount'] > $charge['saved']);

        $shares = PurchaseShare::query()
            ->whereIn('purchase_id', $charges->pluck('purchase_id')->unique())
            ->with('purchase.creditCard')
            ->get()
            ->groupBy('purchase_id');

        // What the others paid, by purchase and closing
        $othersPaid = $shares->map(function (Collection $purchaseShares) {
            $purchaseCharges = ShareAllocation::charges($purchaseShares->first()->purchase);

            return $purchaseShares->reduce(function (array $paid, PurchaseShare $share) use ($purchaseCharges) {
                foreach (ShareAllocation::of($share, Money::toCents($share->paid), $purchaseCharges) as $closing => $cents) {
                    $paid[$closing] = ($paid[$closing] ?? 0) + $cents;
                }

                return $paid;
            }, []);
        });

        return $charges->sum(function (array $charge) use ($shares, $othersPaid) {
            $chargeCents = Money::toCents($charge['amount']);
            $savedCents = Money::toCents($charge['saved']);
            $purchaseShares = $shares->get($charge['purchase_id']);

            if (! $purchaseShares) {
                return $chargeCents - $savedCents;
            }

            $purchaseCents = Money::toCents($purchaseShares->first()->purchase->getRawOriginal('amount'));
            $unassignedCents = $purchaseCents - $purchaseShares->sum(fn (PurchaseShare $share) => Money::toCents($share->getRawOriginal('amount')));
            $partCents = ShareAllocation::partOf($chargeCents, $unassignedCents, $purchaseCents);
            $ownSavedCents = max(0, $savedCents - ($othersPaid->get($charge['purchase_id'])[$charge['closing_date']] ?? 0));

            return max(0, $partCents - $ownSavedCents);
        });
    }

    /**
     * The installments still to save of what one person pays all of: in
     * Guardado now or to put back. Marking one saves it there.
     */
    private static function installments(Collection $monthly, SavingsOverview $overview): Collection
    {
        $payers = $monthly->keyBy('purchase_id');

        return $overview->cards
            ->flatMap(fn (array $card) => collect($card['charges'])->map(fn (array $charge) => [
                ...$charge,
                'card_name' => $card['name'],
                'read_only' => $card['read_only'],
            ]))
            ->concat($overview->replenish['charges'])
            ->filter(fn (array $charge) => $payers->has($charge['purchase_id'])
                && Money::toCents($charge['saved']) < Money::toCents($charge['amount']))
            ->map(fn (array $charge) => [
                'id' => $charge['purchase_id'],
                'kind' => 'charge',
                'closing_date' => $charge['closing_date'],
                'name' => $payers->get($charge['purchase_id'])->name,
                'concept' => $charge['concept'],
                'date' => $charge['date'],
                'card_name' => $charge['card_name'],
                'read_only' => $charge['read_only'],
                'amount' => (float) $charge['amount'],
                'paid' => (float) $charge['saved'],
                'updated_at' => null,
            ]);
    }

    private static function row(array $share): array
    {
        return collect($share)->except('updated_at')->all();
    }
}
