<?php

namespace App\Purchases;

use App\CreditCards\BillingCycle;
use App\Http\Controllers\Controller;
use App\Savings\OwedByPeople;
use App\Savings\PaidClosingCharges;
use App\Savings\SavingsOverview;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Who pays part of the purchases and how much they still owe; marking
 * what someone paid: all of it takes them off the list, less puts them
 * back. What they pay of a single payment purchase is saved in Guardado
 * too.
 */
class PurchaseShareController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('WhoPays/Index', [
            ...OwedByPeople::of($user, SavingsOverview::of($user)),
            // What marking a payment also saved in Guardado
            'status' => session('status'),
        ]);
    }

    public function update(Request $request, PurchaseShare $purchaseShare): RedirectResponse
    {
        // A read-only card can't be marked either
        $this->authorize('update', $purchaseShare->purchase);

        $validated = $request->validate([
            'amount' => ['required', ...Money::rules('0')],
        ]);

        $cents = Money::toCents($validated['amount']);
        $owed = Money::toCents($purchaseShare->amount);

        if ($cents > $owed) {
            throw ValidationException::withMessages([
                'amount' => 'No puede ser más de su parte: '.number_format($owed / 100, 2).'.',
            ]);
        }

        $savedCents = DB::transaction(function () use ($purchaseShare, $cents) {
            $previous = Money::toCents($purchaseShare->paid);
            $purchaseShare->update(['paid' => Money::fromCents($cents)]);

            return $this->save($purchaseShare, $cents - $previous);
        });

        return back()->with('status', match (true) {
            $savedCents > 0 => 'También se guardaron '.self::currency($savedCents).' en Guardado.',
            $savedCents < 0 => 'También se quitaron '.self::currency(-$savedCents).' de Guardado.',
            default => null,
        });
    }

    /**
     * What someone pays of a single payment purchase goes to the pockets:
     * it's marked as saved too, on top of what was saved, up to the charge.
     * Unticked, only what their payments saved is taken back. In
     * installments it's marked by hand in Guardado, as each one comes.
     * A closing paid before the card was followed in Guardado is skipped:
     * marking it would put everything of it as owed to the pockets.
     *
     * @return int cents saved, negative when taken back
     */
    private function save(PurchaseShare $share, int $deltaCents): int
    {
        $purchase = $share->purchase;
        $creditCard = $purchase->creditCard;
        $lastPaid = PaidClosingCharges::lastPaid($creditCard);
        $firstMarked = PaidClosingCharges::firstMarked($creditCard);
        $charges = ShareAllocation::charges($purchase);
        $closing = array_key_first($charges);
        $day = BillingCycle::day($closing);

        if (count($charges) > 1 || ($day->lte($lastPaid) && (! $firstMarked || $day->lt($firstMarked)))) {
            return 0;
        }

        $saving = $purchase->savings()->firstOrNew(['closing_date' => $closing]);
        $current = Money::toCents($saving->amount);
        $fromShares = Money::toCents($saving->from_shares);
        $change = $deltaCents > 0
            ? min($deltaCents, $charges[$closing] - $current)
            : -min(-$deltaCents, $fromShares);

        if ($change === 0) {
            return 0;
        }

        $amount = $current + $change;
        $saving->fill([
            'amount' => Money::fromCents($amount),
            'from_shares' => Money::fromCents($fromShares + $change),
            // As when marking it in Guardado: a paid closing is put back
            'replenished_at' => $amount > 0 && $day->lte($lastPaid) ? ($saving->replenished_at ?? now()) : null,
        ])->save();

        return $change;
    }

    private static function currency(int $cents): string
    {
        return '$'.number_format($cents / 100, 2);
    }
}
