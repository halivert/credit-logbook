<?php

namespace App\Savings;

use App\Purchases\Purchase;
use App\Support\Money;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money set aside for what a purchase charges at a closing, all of it or
 * part.
 */
class Saving extends Model
{
    use HasUuids;

    protected $fillable = [
        'closing_date',
        'amount',
        'from_shares',
        'replenished_at',
    ];

    protected $casts = [
        'closing_date' => 'date:Y-m-d',
        'amount' => 'decimal:2',
        // Of the amount, what was saved when someone paid their part
        'from_shares' => 'decimal:2',
        // Saved after its closing was paid: put back in the pockets
        'replenished_at' => 'immutable_datetime',
    ];

    protected static function booted(): void
    {
        // Lowered by hand, it can't keep more from payments than it has
        static::saving(function (Saving $saving) {
            $saving->from_shares = Money::fromCents(min(
                Money::toCents($saving->from_shares),
                Money::toCents($saving->amount),
            ));
        });
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }
}
