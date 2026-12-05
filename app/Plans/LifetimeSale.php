<?php

namespace App\Plans;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A Lifetime sold. Never deleted: it outlives the account (user_id is null
 * once it's deleted) and a refund only marks it, so the seat stays taken.
 */
class LifetimeSale extends Model
{
    use HasUuids;

    protected $fillable = [
        'founder_price',
    ];

    protected $casts = [
        'founder_price' => 'boolean',
        'refunded_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
