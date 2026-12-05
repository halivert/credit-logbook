<?php

namespace App\Plans;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A Lifetime sold. Outlives the account: user_id is null once it's deleted,
 * and the seat stays taken.
 */
class LifetimeSale extends Model
{
    use HasUuids;

    protected $fillable = [
        'founder_price',
    ];

    protected $casts = [
        'founder_price' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
