<?php

namespace App\Purchases;

use App\Support\Money;
use Illuminate\Validation\Validator;

/**
 * Who else pays a purchase and how much: names written by hand, and never
 * more than the purchase between them. Returns aren't shared.
 */
trait ValidatesShares
{
    /**
     * @return array<string, array<int, string>>
     */
    protected function shareRules(): array
    {
        return [
            'shares' => [$this->isRefund() ? 'prohibited' : 'nullable', 'array', 'max:20'],
            'shares.*.name' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'shares.*.amount' => ['required', ...Money::rules()],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $shared = collect($this->input('shares', []))
                    ->sum(fn (array $share) => Money::toCents($share['amount']));

                if ($shared > Money::toCents($this->input('amount'))) {
                    $validator->errors()->add('shares', 'Entre todos no pueden pagar más que el importe.');
                }
            },
        ];
    }

    public function shareAttributes(): array
    {
        return [
            'shares.*.name' => 'nombre',
            'shares.*.amount' => 'monto',
        ];
    }

    abstract protected function isRefund(): bool;
}
