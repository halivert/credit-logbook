<?php

namespace App\Purchases;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Part of a purchase someone else pays: what isn't given to anyone is the
 * card holder's.
 */
class PurchaseShare extends Model
{
    use HasUuids;

    protected $fillable = [
        'name',
        'amount',
    ];

    protected $casts = [
        'name' => 'encrypted',
        'amount' => 'decimal:2',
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
            ->unique(fn (string $name) => mb_strtolower($name))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }
}
