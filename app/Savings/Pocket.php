<?php

namespace App\Savings;

use App\Models\User;
use App\Support\Casts\EncryptedMoney;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A savings pocket at the bank, with how much it has now.
 */
class Pocket extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'name',
        'balance',
    ];

    /** Policies load the account; it mustn't go to the pages with it */
    protected $hidden = [
        'user',
    ];

    protected $casts = [
        'name' => 'encrypted',
        'balance' => EncryptedMoney::class,
    ];

    protected static function newFactory(): Factory
    {
        return PocketFactory::new();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
