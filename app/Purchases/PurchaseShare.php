<?php

namespace App\Purchases;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Who pays part of a purchase, and how much of it they paid so far: what
 * isn't given to anyone is the default.
 */
class PurchaseShare extends Model
{
    use HasUuids;

    protected $fillable = [
        'name',
        'amount',
        // Only from Guardado, not from the purchase's form
        'paid',
    ];

    protected $casts = [
        'name' => 'encrypted',
        'amount' => 'decimal:2',
        'paid' => 'decimal:2',
    ];

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    /**
     * The names someone already used, to suggest them. They're encrypted:
     * told apart once read.
     *
     * @return list<string>
     */
    public static function namesOf(User $user): array
    {
        return self::query()
            ->whereHas('purchase.creditCard', fn ($query) => $query->whereBelongsTo($user))
            ->get(['name'])
            ->pluck('name')
            ->concat($user->replenishments()->whereNotNull('name')->get(['name'])->pluck('name'))
            ->unique(fn (string $name) => mb_strtolower($name))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }
}
