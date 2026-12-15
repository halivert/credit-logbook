<?php

namespace App\Savings;

use App\Http\Controllers\Controller;
use App\Support\Money;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The savings pockets: how much each has, checked against what's saved,
 * and how a payment is split among them.
 */
class DispersionController extends Controller
{
    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'monto' => ['nullable', ...Money::rules('0')],
        ]);

        $overview = SavingsOverview::of($request->user());
        $pockets = $request->user()->pockets()->orderBy('created_at')->get();
        $dispersion = new Dispersion($pockets);

        // What's left to pay of the cards, unless another amount is asked
        $amountCents = isset($validated['monto'])
            ? Money::toCents($validated['monto'])
            : $overview->toPayCents();

        $inPocketsCents = $dispersion->totalCents();
        $expectedCents = $overview->expectedInPocketsCents();

        return Inertia::render('Savings/Dispersion', [
            'pockets' => $pockets->map(fn (Pocket $pocket) => [
                'id' => $pocket->id,
                'name' => $pocket->name,
                'balance' => $pocket->balance,
                'share' => $dispersion->share($pocket),
            ]),
            'inPockets' => Money::fromCents($inPocketsCents),
            'expected' => Money::fromCents($expectedCents),
            'saved' => Money::fromCents($overview->savedCents()),
            'paid' => Money::fromCents($overview->paidCents()),
            'replenish' => Money::fromCents($overview->replenishCents()),
            // Positive is more than there should be, negative missing
            'difference' => Money::fromCents($inPocketsCents - $expectedCents),
            'toPay' => Money::fromCents($overview->toPayCents()),
            'amount' => Money::fromCents($amountCents),
            'split' => $pockets->isEmpty() ? [] : $dispersion->split($amountCents)->map(fn (array $part) => [
                'pocket_id' => $part['pocket']->id,
                'name' => $part['pocket']->name,
                'amount' => Money::fromCents($part['cents']),
            ]),
        ]);
    }
}
