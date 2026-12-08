<?php

namespace App\StatementImports;

use App\CreditCards\BillingCycle;
use App\CreditCards\CreditCard;
use App\Purchases\StorePurchaseRequest;
use App\Support\Money;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * The movements of one statement, as the person reviewed them in the
 * browser. The text they pasted never comes here: only these rows, checked
 * again with the same limits as the purchase form.
 *
 * @property CreditCard $creditCard
 */
class StoreStatementImportRequest extends FormRequest
{
    public const MAX_ROWS = 500;

    public const KINDS = ['purchase', 'refund', 'installments', 'fee'];

    public function authorize(): Response
    {
        return Gate::inspect('update', $this->creditCard);
    }

    public function rules(): array
    {
        $installments = 'exclude_unless:rows.*.kind,installments';

        return [
            'closing_date' => 'required|date_format:Y-m-d|before_or_equal:today',
            // Pago para no generar intereses, for the reconciliation
            'to_avoid_interest' => ['nullable', ...Money::rules('0')],

            'rows' => 'present|array|max:'.self::MAX_ROWS,
            'rows.*.kind' => 'required|in:'.implode(',', self::KINDS),
            'rows.*.date' => 'required|date_format:Y-m-d|before_or_equal:closing_date',
            'rows.*.applied_on' => 'nullable|date_format:Y-m-d|after_or_equal:rows.*.date|before_or_equal:closing_date',
            'rows.*.concept' => 'required|string|max:255',
            // The sign is checked per kind below: only the bank's charges
            // can be negative (a bonificación); returns come positive
            'rows.*.amount' => ['required', 'decimal:0,2', 'not_in:0', 'min:-'.Money::MAX, 'max:'.Money::MAX],

            'rows.*.installment_count' => [$installments, 'required', 'integer', 'min:1', 'max:'.StorePurchaseRequest::MAX_INSTALLMENTS],
            'rows.*.installment_number' => [$installments, 'required', 'integer', 'min:1', 'lte:rows.*.installment_count'],
            'rows.*.installment_amount' => [$installments, 'nullable', ...Money::rules(), 'lte:rows.*.amount'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $statement = $this->statement();

            if (! $statement) {
                $validator->errors()->add('closing_date', 'Ese corte no coincide con los de esta tarjeta, que cierra los días '
                    .$this->creditCard->closing_date.'. ¿Es el estado de cuenta de otra tarjeta?');

                return;
            }

            foreach ($this->input('rows') as $index => $row) {
                if ($row['kind'] !== 'fee' && (float) $row['amount'] < 0) {
                    $validator->errors()->add("rows.{$index}.amount", 'El monto debe ser positivo.');
                }

                if ($row['kind'] === 'installments' && $statement->installmentsAppliedOn(
                    BillingCycle::day($row['date']),
                    (int) $row['installment_number'],
                ) === false) {
                    $validator->errors()->add(
                        "rows.{$index}.installment_number",
                        "Con esa fecha de compra este corte no puede cobrar la mensualidad {$row['installment_number']}.",
                    );
                }
            }
        }];
    }

    /**
     * The card's closing the statement belongs to, only if it already
     * happened.
     */
    public function statement(): ?ImportedStatement
    {
        $cycle = $this->creditCard->billingCycle();
        $closing = ImportedStatement::closingFor($cycle, BillingCycle::day($this->input('closing_date')));

        if (! $closing || $closing->gt($cycle->lastClosing())) {
            return null;
        }

        return new ImportedStatement($cycle, $closing);
    }

    public function attributes(): array
    {
        return [
            'closing_date' => 'fecha de corte',
            'to_avoid_interest' => 'pago para no generar intereses',
            'rows' => 'movimientos',
            'rows.*.kind' => 'tipo',
            'rows.*.date' => __('labels.date'),
            'rows.*.applied_on' => __('labels.applied_on'),
            'rows.*.concept' => __('labels.concept'),
            'rows.*.amount' => __('labels.amount'),
            'rows.*.installment_count' => __('labels.installment_count'),
            'rows.*.installment_number' => 'mensualidad',
            'rows.*.installment_amount' => __('labels.installment_amount'),
        ];
    }

    public function messages(): array
    {
        return [
            'rows.*.date.before_or_equal' => 'Es posterior a la fecha de corte.',
            'rows.*.applied_on.before_or_equal' => 'Es posterior a la fecha de corte.',
            'rows.*.amount.not_in' => 'El monto no puede ser cero.',
        ];
    }
}
