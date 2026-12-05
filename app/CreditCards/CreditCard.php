<?php

namespace App\CreditCards;

use App\Models\User;
use App\Payments\Payment;
use App\Purchases\Purchase;
use App\Reconciliations\Adjustment;
use App\Reconciliations\BankStatement;
use App\Reconciliations\Reconciliation;
use App\Support\Money;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class CreditCard extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'name',
        'due_date',
        'closing_date',
        'interest_rate',
        'limit',
        'timezone',
    ];

    protected $casts = [
        'due_date' => 'integer',
        'closing_date' => 'integer',
        'interest_rate' => 'decimal:2',
        'name' => 'encrypted',
        'limit' => 'encrypted',
    ];

    protected $appends = [
        'next_due_date',
        'next_closing_date',
    ];

    /**
     * Cards are sent to the pages whole: once loaded, the account would go
     * with them (see User::PUBLIC_ATTRIBUTES for what may)
     */
    protected $hidden = [
        'user',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Over the owner's plan limit: it can be seen and deleted, not changed */
    public function isReadOnly(): bool
    {
        return ! ($this->user->writableCreditCardIds()?->contains($this->id) ?? true);
    }

    public function purchases(): HasMany
    {
        // Installment progress depends on the card's closing dates
        return $this->hasMany(Purchase::class)->chaperone();
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(Adjustment::class);
    }

    public function bankStatements(): HasMany
    {
        return $this->hasMany(BankStatement::class);
    }

    protected function nextClosingDate(): Attribute
    {
        return new Attribute(
            fn () => $this->billingCycle()->nextClosing()->toDateString()
        );
    }

    protected function nextDueDate(): Attribute
    {
        return new Attribute(
            fn () => $this->billingCycle()->nextDue()->toDateString()
        );
    }

    /**
     * The statement of the latest closing, from the logbook.
     */
    public function statement(): Statement
    {
        $charges = $this->purchases()
            ->get(['id', 'credit_card_id', 'date', 'applied_on', 'amount', 'installment_count', 'installment_amount', 'commission'])
            ->map(fn (Purchase $purchase) => [
                'day' => $purchase->day(),
                'cents' => Money::toCents($purchase->getRawOriginal('amount')),
                'plan' => $purchase->installmentPlan(),
            ])
            ->concat($this->adjustments()->toBase()->get(['date', 'amount'])->map(
                fn (object $adjustment) => [
                    'day' => BillingCycle::day($adjustment->date),
                    'cents' => Money::toCents($adjustment->amount),
                    'plan' => null,
                ]
            ));

        $payments = $this->payments()
            ->toBase()
            ->get(['date', 'amount'])
            ->map(fn (object $payment) => [
                'day' => BillingCycle::day($payment->date),
                'cents' => Money::toCents($payment->amount),
            ]);

        $cycle = $this->billingCycle();

        return Statement::calculate($cycle, $cycle->today(), $charges, $payments);
    }

    /**
     * The latest statement, and how far it is from what the bank said when
     * that's known (null otherwise).
     */
    protected function currentStatement(): Attribute
    {
        return new Attribute(function () {
            $statement = $this->statement();

            $bankAmount = $this->bankStatements()
                ->where('closing_date', $statement->closing->toDateString())
                ->value('to_avoid_interest');

            return [
                ...$statement->toArray(),
                'bank_difference' => $bankAmount === null ? null : Money::fromCents(
                    Reconciliation::of($statement, Money::toCents($bankAmount))->differenceCents()
                ),
            ];
        });
    }

    public function billingCycle(): BillingCycle
    {
        return BillingCycle::of($this);
    }

    protected function availableCredit(): Attribute
    {
        return new Attribute(
            fn () => Money::fromCents(Money::toCents($this->limit) - $this->balanceCents())
        );
    }

    /**
     * What the bank says you owe: every charge (purchases, including the
     * installments not billed yet, and their commissions) minus every credit
     * (payments and returns, which are negative purchases). Adjustments from
     * reconciling with the bank go either way.
     */
    protected function balanceUsed(): Attribute
    {
        return new Attribute(fn () => Money::fromCents($this->balanceCents()));
    }

    /**
     * The sums are exact in the database (decimal columns), each one is turned
     * into cents before subtracting.
     */
    private function balanceCents(): int
    {
        $charges = $this->purchases()
            ->toBase()
            ->sum(DB::raw('amount + coalesce(commission, 0)'));

        $payments = $this->payments()->toBase()->sum('amount');

        $adjustments = $this->adjustments()->toBase()->sum('amount');

        return Money::toCents($charges) + Money::toCents($adjustments) - Money::toCents($payments);
    }

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory(): Factory
    {
        return CreditCardFactory::new();
    }
}
