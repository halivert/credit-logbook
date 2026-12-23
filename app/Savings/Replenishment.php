<?php

namespace App\Savings;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money taken from the savings pockets without a card charge, to put back:
 * all of it at once or part by part.
 */
class Replenishment extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'date',
        'concept',
        'name',
        'amount',
        'repaid',
        'repaid_at',
    ];

    /** Policies load the account; it mustn't go to the pages with it */
    protected $hidden = [
        'user',
    ];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'concept' => 'encrypted',
        // Who pays it back; empty is the default
        'name' => 'encrypted',
        'amount' => 'decimal:2',
        'repaid' => 'decimal:2',
        'repaid_at' => 'immutable_datetime',
    ];

    protected static function newFactory(): Factory
    {
        return ReplenishmentFactory::new();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
