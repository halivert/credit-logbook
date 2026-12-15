<?php

namespace App\StatementImports;

use App\CreditCards\BillingCycle;
use App\CreditCards\PeriodCharges;
use Carbon\CarbonImmutable;

/**
 * Fits what a bank's statement lists into the card's calendar, so that what
 * is imported shows up on that same statement in the logbook.
 */
final readonly class ImportedStatement
{
    /** Banks move a closing that falls on a holiday or a weekend */
    public const CLOSING_TOLERANCE_DAYS = 5;

    public function __construct(
        public BillingCycle $cycle,
        /** The card's closing the statement belongs to */
        public CarbonImmutable $closing,
    ) {}

    /**
     * The card's closing nearest to the one the bank printed, when it's close
     * enough to be the same; null when it isn't (likely another card's
     * statement).
     */
    public static function closingFor(BillingCycle $cycle, CarbonImmutable $bankClosing): ?CarbonImmutable
    {
        $nearest = collect([$cycle->lastClosing($bankClosing), $cycle->nextClosing($bankClosing)])
            ->sortBy(fn (CarbonImmutable $closing) => abs($closing->diffInDays($bankClosing)))
            ->first();

        return abs($nearest->diffInDays($bankClosing)) <= self::CLOSING_TOLERANCE_DAYS
            ? $nearest
            : null;
    }

    public function periodStart(): CarbonImmutable
    {
        return PeriodCharges::periodStart($this->cycle, $this->closing);
    }

    /**
     * The statement lists what it bills: something dated before its period
     * was applied by the bank on the period's first day at the latest.
     */
    public function appliedOn(CarbonImmutable $date, ?CarbonImmutable $appliedOn): ?CarbonImmutable
    {
        $day = $appliedOn ?? $date;

        return $day->lt($this->periodStart()) ? $this->periodStart() : $appliedOn;
    }

    /**
     * When a purchase in installments counts from so that this closing bills
     * installment number $number, like the statement says: the purchase date
     * when it already does (null), the first day of the period of its first
     * installment when the bank started billing later. False when the
     * purchase is too recent to have billed that many.
     */
    public function installmentsAppliedOn(CarbonImmutable $date, int $number): CarbonImmutable|false|null
    {
        $first = $this->closing;

        for ($i = 1; $i < $number; $i++) {
            $first = $this->cycle->lastClosing($first->subDay());
        }

        if ($date->gt($first)) {
            return false;
        }

        $start = PeriodCharges::periodStart($this->cycle, $first);

        return $date->lt($start) ? $start : null;
    }
}
