<?php

namespace App\Savings;

use App\Http\Controllers\Controller;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Money taken from the savings pockets without a card charge: added by
 * hand, put back all at once or part by part. When someone pays it back,
 * it's marked in Quién paga too.
 */
class ReplenishmentController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'concept' => ['required', 'string', 'max:255'],
            'name' => ['nullable', 'string', 'max:100'],
            'amount' => ['required', ...Money::rules()],
        ]);

        $request->user()->replenishments()->create($validated);

        return back();
    }

    /**
     * How much is put back so far; all of it takes it off the list, to the
     * history. Less than all brings it back.
     */
    public function update(Request $request, Replenishment $replenishment): RedirectResponse
    {
        $this->authorize('update', $replenishment);

        $validated = $request->validate([
            'amount' => ['required', ...Money::rules('0')],
        ]);

        $cents = Money::toCents($validated['amount']);
        $owed = Money::toCents($replenishment->amount);

        if ($cents > $owed) {
            throw ValidationException::withMessages([
                'amount' => 'No puede ser más de lo que sacaste: '.number_format($owed / 100, 2).'.',
            ]);
        }

        $replenishment->update([
            'repaid' => Money::fromCents($cents),
            'repaid_at' => $cents === $owed ? ($replenishment->repaid_at ?? now()) : null,
        ]);

        return back();
    }

    public function destroy(Request $request, Replenishment $replenishment): RedirectResponse
    {
        $this->authorize('delete', $replenishment);

        $replenishment->delete();

        return back();
    }
}
