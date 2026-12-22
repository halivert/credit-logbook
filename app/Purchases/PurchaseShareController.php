<?php

namespace App\Purchases;

use App\Http\Controllers\Controller;
use App\Savings\OwedByPeople;
use App\Savings\SavingsOverview;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Who pays part of the purchases and how much they still owe; marking
 * what someone paid: all of it takes them off the list, less puts them
 * back.
 */
class PurchaseShareController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('WhoPays/Index', OwedByPeople::of($user, SavingsOverview::of($user)));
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

        $purchaseShare->update(['paid' => Money::fromCents($cents)]);

        return back();
    }
}
