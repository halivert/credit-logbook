<?php

namespace App\Savings;

use App\Http\Controllers\Controller;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Savings pockets and how much each has, typed in from the bank.
 */
class PocketController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $request->user()->pockets()->create($this->validated($request));

        return back();
    }

    public function update(Request $request, Pocket $pocket): RedirectResponse
    {
        $this->authorize('update', $pocket);

        $pocket->update($this->validated($request));

        return back();
    }

    public function destroy(Request $request, Pocket $pocket): RedirectResponse
    {
        $this->authorize('delete', $pocket);

        $pocket->delete();

        return back();
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'balance' => ['required', ...Money::rules('0')],
        ]);
    }
}
