<?php

namespace App\Purchases;

use App\Support\Money;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

class UpdatePurchaseRequest extends FormRequest
{
    use ValidatesShares;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->purchase);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array|string>
     */
    public function rules(): array
    {
        $rules = [
            'concept' => 'required|string|max:255',
            'date' => 'required|date_format:Y-m-d|before_or_equal:today',
            // Pending at the bank on the closing day: it may go to the next statement
            'applied_on' => 'nullable|date_format:Y-m-d|after_or_equal:date|before_or_equal:'
                .$this->purchase->creditCard->billingCycle()->openPeriodClosing()->toDateString(),
            'amount' => ['required', ...Money::rules()],
            ...$this->shareRules(),
        ];

        if ($this->purchase->is_installment_purchase) {
            return [
                ...$rules,
                // Empty: the even split, as when it's created
                'installment_amount' => ['nullable', ...Money::rules(), 'lte:amount'],
                'installment_count' => ['required', 'integer', 'min:1', 'max:'.StorePurchaseRequest::MAX_INSTALLMENTS],
                'commission' => ['nullable', ...Money::rules('0')],
                'interest_rate' => ['nullable', 'decimal:0,2', 'min:0', 'max:200'],
            ];
        }

        return $rules;
    }

    protected function isRefund(): bool
    {
        return $this->purchase->is_refund;
    }

    protected function existingShares(): Collection
    {
        return $this->purchase->shares()->get()->keyBy('id');
    }

    public function messages(): array
    {
        return [
            'applied_on.before_or_equal' => 'No puede ser después del siguiente corte de la tarjeta.',
        ];
    }

    public function attributes(): array
    {
        return [
            'concept' => __('labels.concept'),
            'date' => __('labels.date'),
            'applied_on' => __('labels.applied_on'),
            'amount' => __('labels.amount'),
            'installment_amount' => __('labels.installment_amount'),
            'installment_count' => __('labels.installment_count'),
            'commission' => __('labels.commission'),
            'interest_rate' => __('labels.interest_rate'),
            ...$this->shareAttributes(),
        ];
    }

    /**
     * A return keeps being a return: the form shows its amount as positive.
     */
    public function validated($key = null, $default = null)
    {
        $validated = parent::validated();

        if ($this->purchase->is_refund) {
            $validated['amount'] = -abs($validated['amount']);
        }

        if ($this->purchase->is_installment_purchase) {
            $validated['installment_amount'] = InstallmentPlan::installmentOrEven(
                $validated['installment_amount'] ?? null,
                $validated['amount'],
                (int) $validated['installment_count'],
            );
        }

        return data_get($validated, $key, $default);
    }
}
