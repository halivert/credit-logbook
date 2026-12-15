<?php

namespace App\Savings;

use App\CreditCards\CreditCard;
use App\CreditCards\PeriodCharges;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The charges of closings already paid, and how much of each was saved.
 * The card got paid anyway: what wasn't saved is owed to the pockets.
 *
 * Each card counts from the first closing anything of it was marked as
 * saved: the purchases from before using it don't show up, and neither does
 * a card that isn't paid from the pockets.
 */
final class PaidClosingCharges
{
    /**
     * @return Collection<int, array{purchase_id: string, closing_date: string, date: string, concept: string, kind: string, card_name: string, read_only: bool, cents: int, saved_cents: int, replenished_at: ?CarbonImmutable}>
     */
    public static function of(User $user): Collection
    {
        $writable = $user->writableCreditCardIds();

        return $user->creditCards()->orderBy('created_at')->get()
            ->flatMap(fn (CreditCard $creditCard) => self::ofCard(
                $creditCard,
                $writable !== null && ! $writable->contains($creditCard->id),
            ))
            ->values();
    }

    /**
     * The latest closing already paid: the statement's once it's paid, the
     * one before while it isn't.
     */
    public static function lastPaid(CreditCard $creditCard): CarbonImmutable
    {
        $statement = $creditCard->statement();

        return $statement->remainingCents > 0
            ? $creditCard->billingCycle()->lastClosing($statement->closing->subDay())
            : $statement->closing;
    }

    /** The first closing anything of the card was marked as saved */
    public static function firstMarked(CreditCard $creditCard): ?CarbonImmutable
    {
        $first = Saving::query()
            ->whereHas('purchase', fn ($query) => $query->whereBelongsTo($creditCard))
            ->min('closing_date');

        return $first
            ? $creditCard->billingCycle()->nextClosing(CarbonImmutable::parse($first)->startOfDay())
            : null;
    }

    private static function ofCard(CreditCard $creditCard, bool $readOnly): Collection
    {
        $first = self::firstMarked($creditCard);

        if (! $first) {
            return collect();
        }

        $cycle = $creditCard->billingCycle();
        $last = self::lastPaid($creditCard);
        $closings = [];

        for ($closing = $first; $closing->lte($last); $closing = $cycle->nextClosing($closing->addDay())) {
            $closings[] = $closing;
        }

        $charges = collect($closings)->flatMap(fn (CarbonImmutable $closing) => PeriodCharges::of($creditCard, $closing)
            ->where('cents', '>', 0)
            ->map(fn (array $charge) => [...$charge, 'closing_date' => $closing->toDateString()]));

        $savings = Saving::query()
            ->whereIn('purchase_id', $charges->pluck('purchase_id')->unique())
            ->get()
            ->keyBy(fn (Saving $saving) => "{$saving->purchase_id}|{$saving->closing_date->toDateString()}");

        return $charges->map(function (array $charge) use ($creditCard, $readOnly, $savings) {
            $saving = $savings->get("{$charge['purchase_id']}|{$charge['closing_date']}");

            return [
                'purchase_id' => $charge['purchase_id'],
                'closing_date' => $charge['closing_date'],
                'date' => $charge['date'],
                'concept' => $charge['concept'],
                'kind' => $charge['kind'],
                'card_name' => $creditCard->name,
                'read_only' => $readOnly,
                'cents' => $charge['cents'],
                // Never more than the charge, in case the purchase changed
                'saved_cents' => $saving ? min($charge['cents'], Money::toCents($saving->amount)) : 0,
                'replenished_at' => $saving?->replenished_at,
            ];
        });
    }
}
