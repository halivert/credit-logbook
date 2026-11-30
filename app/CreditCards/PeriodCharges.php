<?php

namespace App\CreditCards;

use App\Purchases\Purchase;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What one closing bills from a card's purchases: those of its period, at
 * once, and the installment that falls on it of each purchase in
 * installments. Reconciliation lists them and savings marks them.
 */
final class PeriodCharges
{
    /**
     * The period that ends on $closing starts the day after the closing
     * before it.
     *
     * @return Collection<int, array{purchase_id: string, date: string, concept: string, cents: int, kind: string}>
     */
    public static function of(CreditCard $creditCard, CarbonImmutable $closing): Collection
    {
        $cycle = $creditCard->billingCycle();
        $from = self::periodStart($cycle, $closing);
        $range = [$from->toDateString(), $closing->toDateString()];

        $purchases = $creditCard->purchases()
            ->whereNull('installment_count')
            ->whereRaw('coalesce(applied_on, date) between ? and ?', $range)
            ->get()
            ->map(fn (Purchase $purchase) => [
                'purchase_id' => $purchase->id,
                'date' => $purchase->day()->toDateString(),
                'concept' => $purchase->concept,
                'cents' => Money::toCents($purchase->getRawOriginal('amount')),
                'kind' => $purchase->is_refund ? 'refund' : 'purchase',
            ]);

        $installments = $creditCard->purchases()
            ->whereNotNull('installment_count')
            ->whereRaw('coalesce(applied_on, date) <= ?', [$closing->toDateString()])
            ->get()
            ->map(fn (Purchase $purchase) => self::installment($cycle, $purchase, $from, $closing))
            ->filter();

        return $purchases->concat($installments)->sortBy('date')->values();
    }

    public static function periodStart(BillingCycle $cycle, CarbonImmutable $closing): CarbonImmutable
    {
        return $cycle->lastClosing($closing->subDay())->addDay();
    }

    private static function installment(BillingCycle $cycle, Purchase $purchase, CarbonImmutable $from, CarbonImmutable $closing): ?array
    {
        $plan = $purchase->installmentPlan();
        $before = min($cycle->closingsBetween($purchase->day(), $from->subDay()), $plan->count);
        $after = min($cycle->closingsBetween($purchase->day(), $closing), $plan->count);

        if ($after === $before) {
            return null;
        }

        return [
            'purchase_id' => $purchase->id,
            'date' => $closing->toDateString(),
            'concept' => "{$purchase->concept} · mensualidad {$after} de {$plan->count}",
            'cents' => $plan->billedCents($after) - $plan->billedCents($before)
                + ($before === 0 ? $plan->commissionCents : 0),
            'kind' => 'installment',
        ];
    }
}
