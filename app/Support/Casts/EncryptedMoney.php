<?php

namespace App\Support\Casts;

use App\Support\Money;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * An amount stored encrypted, read like a decimal:2 cast ("8000.00").
 *
 * @implements CastsAttributes<string, string|int|float>
 */
class EncryptedMoney implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : Crypt::decryptString($value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null
            ? null
            : Crypt::encryptString(self::format($value));
    }

    public static function format(string|int|float $value): string
    {
        return number_format(Money::toCents($value) / 100, 2, '.', '');
    }
}
