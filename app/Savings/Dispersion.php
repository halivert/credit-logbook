<?php

namespace App\Savings;

use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * How a payment is split among the savings pockets: each pays the part of
 * the total it holds. If 1 has 20% of what's in the pockets and another
 * 80%, of $6,183 the first takes $1,236.60 and the second $4,946.40.
 */
final class Dispersion
{
    /**
     * @param  Collection<int, Pocket>  $pockets
     */
    public function __construct(private readonly Collection $pockets) {}

    public function totalCents(): int
    {
        return $this->pockets->sum(fn (Pocket $pocket) => Money::toCents($pocket->balance));
    }

    /**
     * The part of each payment the pocket pays, 0 to 1. While they're all
     * empty, all the same.
     */
    public function share(Pocket $pocket): float
    {
        $total = $this->totalCents();

        return $total > 0
            ? Money::toCents($pocket->balance) / $total
            : 1 / $this->pockets->count();
    }

    /**
     * Each pocket's part in cents. They add up to the amount exactly, none
     * below zero: each takes up to where its share ends, rounded, minus
     * where the one before ended.
     *
     * @return Collection<int, array{pocket: Pocket, cents: int}>
     */
    public function split(int $cents): Collection
    {
        $total = $this->totalCents();
        $count = $this->pockets->count();
        $held = 0;
        $taken = 0;

        return $this->pockets->values()->map(function (Pocket $pocket, int $index) use ($cents, $total, $count, &$held, &$taken) {
            $held += Money::toCents($pocket->balance);
            $upTo = (int) round($total > 0 ? $cents * $held / $total : $cents * ($index + 1) / $count);
            $part = $upTo - $taken;
            $taken = $upTo;

            return ['pocket' => $pocket, 'cents' => $part];
        });
    }
}
