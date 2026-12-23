<?php

namespace App\Savings;

use App\CreditCards\BillingCycle;
use App\CreditCards\PeriodCharges;
use App\Http\Controllers\Controller;
use App\Purchases\Purchase;
use App\Purchases\PurchaseShare;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Money set aside in savings pockets to pay the cards: each charge still
 * to pay is marked as saved, all of it or part, and the total says how much
 * is missing or left over.
 */
class SavingsController extends Controller
{
    public function index(Request $request): Response
    {
        $overview = SavingsOverview::of($request->user());

        return Inertia::render('Savings/Index', [
            'cards' => $overview->cards,
            'charged' => Money::fromCents($overview->chargedCents()),
            'saved' => Money::fromCents($overview->savedCents()),
            'base' => Money::fromCents($overview->baseCents()),
            'difference' => Money::fromCents($overview->savedCents() - $overview->chargedCents()),
            'replenish' => $overview->replenish,
            'missing' => Money::fromCents($overview->missingCents()),
            'cardLimit' => $request->user()->plan()->cardLimit(),
            // To suggest who pays back what was taken from the pockets
            'shareNames' => PurchaseShare::namesOf($request->user()),
        ]);
    }

    /**
     * Saves $amount of what the purchase charges at the closing; 0 unmarks
     * it.
     */
    public function update(Request $request, Purchase $purchase): RedirectResponse
    {
        // A read-only card can't be marked either
        $this->authorize('update', $purchase);

        $validated = $request->validate([
            'closing_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', ...Money::rules('0')],
        ]);

        $creditCard = $purchase->creditCard;
        $closing = BillingCycle::day($validated['closing_date']);

        $charge = $creditCard->billingCycle()->lastClosing($closing)->equalTo($closing)
            ? PeriodCharges::of($creditCard, $closing)->firstWhere('purchase_id', $purchase->id)
            : null;

        if (! $charge || $charge['cents'] <= 0) {
            throw ValidationException::withMessages([
                'closing_date' => 'Esa compra no tiene un cargo en ese corte.',
            ]);
        }

        $cents = Money::toCents($validated['amount']);

        if ($cents > $charge['cents']) {
            throw ValidationException::withMessages([
                'amount' => 'No puede ser más de lo que se cobra: '.number_format($charge['cents'] / 100, 2).'.',
            ]);
        }

        // Unmarked it stays at 0: the card keeps counting from its first
        // closing marked
        $saving = $purchase->savings()->firstOrNew(['closing_date' => $closing->toDateString()]);
        $fromShares = Money::toCents($saving->from_shares);
        $payer = self::onlyPayer($purchase);

        if (! $payer && $cents < $fromShares) {
            throw ValidationException::withMessages([
                'amount' => 'Ya pagaron '.number_format($fromShares / 100, 2).' en Quién paga: desmárcalo ahí.',
            ]);
        }

        DB::transaction(function () use ($saving, $payer, $cents, $fromShares, $closing, $creditCard) {
            // Paid by one person only: what's saved is what they paid
            $payer?->update(['paid' => Money::fromCents($cents)]);

            $saving->fill([
                'amount' => Money::fromCents($cents),
                'from_shares' => Money::fromCents($payer ? $cents : $fromShares),
                // The closing was paid without it: it's put back
                'replenished_at' => $cents > 0 && $closing->lte(PaidClosingCharges::lastPaid($creditCard)) ? now() : null,
            ])->save();
        });

        return back();
    }

    /**
     * The one who pays all of a single payment purchase, if anyone does:
     * then saving it and their paying it are the same money. Otherwise,
     * what someone paid is unmarked in Quién paga, where it's theirs.
     */
    private static function onlyPayer(Purchase $purchase): ?PurchaseShare
    {
        $shares = $purchase->shares()->get();

        return ! $purchase->installmentPlan()
            && $shares->count() === 1
            && Money::toCents($shares->first()->getRawOriginal('amount')) === Money::toCents($purchase->getRawOriginal('amount'))
            ? $shares->first()
            : null;
    }
}
