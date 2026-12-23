<?php

namespace App\Purchases;

use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Validation\Validator;

/**
 * Who pays a purchase and how much: names written by hand, never more than
 * the purchase between them, and never less than what each already paid.
 * Returns aren't shared.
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
            // Those already there keep what they paid
            'shares.*.id' => ['nullable', 'uuid'],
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

                $existing = $this->existingShares();

                foreach ($this->input('shares', []) as $index => $share) {
                    if (empty($share['id'])) {
                        continue;
                    }

                    $current = $existing->get($share['id']);

                    if (! $current) {
                        $validator->errors()->add("shares.{$index}.name", 'Esa persona ya no está en la compra. Recarga la página.');
                    } elseif (Money::toCents($share['amount']) < Money::toCents($current->paid)) {
                        $validator->errors()->add("shares.{$index}.amount", 'Ya pagó '.number_format((float) $current->paid, 2).': no puede ser menos.');
                    }
                }
            },
        ];
    }

    public function shareAttributes(): array
    {
        return [
            // Those already there keep what they paid
            'shares.*.id' => ['nullable', 'uuid'],
            'shares.*.name' => 'nombre',
            'shares.*.amount' => 'monto',
        ];
    }

    abstract protected function isRefund(): bool;

    /**
     * @return Collection<string, PurchaseShare> by id
     */
    abstract protected function existingShares(): Collection;
}
