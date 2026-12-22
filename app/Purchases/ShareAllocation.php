<?php

namespace App\Purchases;

use App\Support\Money;

/**
 * Where what someone paid of their part goes: their part of each charge of
 * the purchase, oldest first. A single payment purchase has one charge, one
 * in installments has one per closing.
 *
 * Their part of a charge is in proportion to their part of the purchase.
 */
final class ShareAllocation
{
    /**
     * What the purchase charges at each closing it charges, oldest first.
     *
     * @return array<string, int> cents by closing date ("Y-m-d")
     */
    public static function charges(Purchase $purchase): array
    {
        $cycle = $purchase->creditCard->billingCycle();
        $closing = $cycle->nextClosing($purchase->day());
        $plan = $purchase->installmentPlan();

        if (! $plan) {
            return [$closing->toDateString() => Money::toCents($purchase->getRawOriginal('amount'))];
        }

        $charges = [];

        for ($installment = 1; $installment <= $plan->count; $installment++) {
            $charges[$closing->toDateString()] = $plan->billedCents($installment) - $plan->billedCents($installment - 1)
                + ($installment === 1 ? $plan->commissionCents : 0);
            $closing = $cycle->nextClosing($closing->addDay());
        }

        return $charges;
    }

    /** Someone's part of a charge of the purchase */
    public static function partOf(int $chargeCents, int $shareCents, int $purchaseCents): int
    {
        return intdiv($chargeCents * $shareCents + intdiv($purchaseCents, 2), $purchaseCents);
    }

    /**
     * $paidCents of the share over its part of each charge, oldest first.
     *
     * @param  array<string, int>  $charges  from charges()
     * @return array<string, int> cents by closing date
     */
    public static function of(PurchaseShare $share, int $paidCents, array $charges): array
    {
        $purchaseCents = Money::toCents($share->purchase->getRawOriginal('amount'));
        $shareCents = Money::toCents($share->getRawOriginal('amount'));
        $allocation = [];

        foreach ($charges as $closing => $chargeCents) {
            $cents = min($paidCents, self::partOf($chargeCents, $shareCents, $purchaseCents));
            $allocation[$closing] = $cents;
            $paidCents -= $cents;
        }

        // Rounding may leave a cent: it goes to the last charge
        if ($paidCents > 0 && $allocation) {
            $allocation[array_key_last($allocation)] += $paidCents;
        }

        return $allocation;
    }
}
