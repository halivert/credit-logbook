<?php

namespace App\Savings;

use App\Purchases\Purchase;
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
    ];

    protected $casts = [
        'closing_date' => 'date:Y-m-d',
        'amount' => 'decimal:2',
    ];

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }
}
