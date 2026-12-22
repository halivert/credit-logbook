<?php

namespace App\Purchases;

use App\CreditCards\BillingCycle;
use App\Http\Controllers\Controller;
use App\Savings\OwedByPeople;
use App\Savings\PaidClosingCharges;
use App\Savings\Saving;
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
 * back. What they pay is saved in Guardado too.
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

            return $this->save($purchaseShare, $previous, $cents);
        });

        return back()->with('status', match (true) {
            $savedCents > 0 => 'También se guardaron '.self::currency($savedCents).' en Guardado.',
            $savedCents < 0 => 'También se quitaron '.self::currency(-$savedCents).' de Guardado.',
            default => null,
        });
    }

    /**
     * What someone pays goes to the pockets: their part of each charge,
     * oldest first, is marked as saved too, on top of what was saved there.
     * A closing paid before the card was followed in Guardado is skipped:
     * marking it would put everything of it as owed to the pockets.
     *
     * @return int cents saved, negative when taken back
     */
    private function save(PurchaseShare $share, int $previousCents, int $paidCents): int
    {
        $purchase = $share->purchase;
        $creditCard = $purchase->creditCard;
        $charges = ShareAllocation::charges($purchase);
        $before = ShareAllocation::of($share, $previousCents, $charges);
        $after = ShareAllocation::of($share, $paidCents, $charges);
        $lastPaid = PaidClosingCharges::lastPaid($creditCard);
        $firstMarked = PaidClosingCharges::firstMarked($creditCard);
        $savings = $purchase->savings()->get()->keyBy(fn (Saving $saving) => $saving->closing_date->toDateString());
        $savedCents = 0;

        foreach ($charges as $closing => $chargeCents) {
            $delta = $after[$closing] - $before[$closing];
            $day = BillingCycle::day($closing);

            if ($delta === 0 || ($day->lte($lastPaid) && (! $firstMarked || $day->lt($firstMarked)))) {
                continue;
            }

            $saving = $savings->get($closing);
            $current = $saving ? Money::toCents($saving->amount) : 0;
            $amount = max(0, min($chargeCents, $current + $delta));

            if ($amount === $current) {
                continue;
            }

            $purchase->savings()->updateOrCreate(
                ['closing_date' => $closing],
                [
                    'amount' => Money::fromCents($amount),
                    // As when marking it in Guardado: a paid closing is put back
                    'replenished_at' => $amount > 0 && $day->lte($lastPaid) ? ($saving?->replenished_at ?? now()) : null,
                ],
            );

            $savedCents += $amount - $current;
        }

        return $savedCents;
    }

    private static function currency(int $cents): string
    {
        return '$'.number_format($cents / 100, 2);
    }
}
