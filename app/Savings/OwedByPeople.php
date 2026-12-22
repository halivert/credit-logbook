<?php

namespace App\Savings;

use App\Models\User;
use App\Purchases\PurchaseShare;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * Who pays part of the purchases and how much they still owe: their whole
 * part from the start, less what they paid, like a row per person crossed
 * out as they pay. Names written differently ("Ana", "ana") are one.
 */
final class OwedByPeople
{
    /** How many paid in full are kept to untick by mistake */
    private const HISTORY = 20;

    /**
     * @return array{people: Collection, paid: Collection}
     */
    public static function of(User $user): array
    {
        $writable = $user->writableCreditCardIds();

        $shares = PurchaseShare::query()
            ->whereHas('purchase.creditCard', fn ($query) => $query->whereBelongsTo($user))
            ->with('purchase.creditCard')
            ->get()
            ->map(fn (PurchaseShare $share) => [
                'id' => $share->id,
                'name' => $share->name,
                'concept' => $share->purchase->concept,
                'date' => $share->purchase->date->toDateString(),
                'card_name' => $share->purchase->creditCard->name,
                'read_only' => $writable !== null && ! $writable->contains($share->purchase->credit_card_id),
                'amount' => (float) $share->amount,
                'paid' => (float) $share->paid,
                'updated_at' => $share->updated_at,
            ]);

        [$owed, $paid] = $shares->partition(fn (array $share) => Money::toCents($share['paid']) < Money::toCents($share['amount']));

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
        ];
    }

    private static function row(array $share): array
    {
        return collect($share)->except('updated_at')->all();
    }
}
