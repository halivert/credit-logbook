<?php

namespace App\Purchases;

use App\CreditCards\CreditCard;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PurchaseController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource([Purchase::class, 'creditCard']);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request, CreditCard $creditCard): Response
    {
        // Adding a purchase missing from a statement: back to reconciling,
        // dated in the closed period
        $reconciling = $request->query('from') === 'reconciliation';

        return Inertia::render('Purchases/Create', [
            'creditCard' => $creditCard,
            'returnTo' => $reconciling ? 'reconciliation' : null,
            'defaultKind' => $request->query('kind') === 'refund' ? 'refund' : null,
            'defaultDate' => $reconciling
                ? $creditCard->billingCycle()->lastClosing()->toDateString()
                : null,
            'maxAppliedOn' => $creditCard->billingCycle()->openPeriodClosing()->toDateString(),
            'shareNames' => PurchaseShare::namesOf($request->user()),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(
        StorePurchaseRequest $request,
        CreditCard $creditCard
    ): RedirectResponse {
        $attrs = $request->validated();

        DB::transaction(function () use ($attrs, $creditCard) {
            $purchase = $creditCard->purchases()->create(Arr::except($attrs, 'shares'));
            $purchase->shares()->createMany(
                collect($attrs['shares'] ?? [])->map(fn (array $share) => Arr::only($share, ['name', 'amount']))
            );
        });

        if ($request->input('return_to') === 'reconciliation') {
            return to_route('credit-cards.reconciliation.show', $creditCard);
        }

        return to_route('credit-cards.show', $creditCard);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Request $request, Purchase $purchase): Response
    {
        return Inertia::render('Purchases/Edit', [
            'purchase' => $purchase->load('shares'),
            'creditCard' => $purchase->creditCard,
            // The attribute includes the commission of the first installment
            'baseInstallmentAmount' => $purchase->installment_count
                ? number_format((float) $purchase->getRawOriginal('installment_amount'), 2, '.', '')
                : null,
            'maxAppliedOn' => $purchase->creditCard->billingCycle()->openPeriodClosing()->toDateString(),
            'shareNames' => PurchaseShare::namesOf($request->user()),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(
        UpdatePurchaseRequest $request,
        Purchase $purchase
    ): RedirectResponse {
        $attrs = $request->validated();

        DB::transaction(function () use ($attrs, $request, $purchase) {
            $purchase->update(Arr::except($attrs, 'shares'));

            // Sent whole from the form: who's left out doesn't pay anymore,
            // who stays keeps what they paid
            if ($request->has('shares')) {
                $this->syncShares($purchase, collect($attrs['shares'] ?? []));
            }
        });

        return to_route('credit-cards.show', $purchase->creditCard);
    }

    private function syncShares(Purchase $purchase, Collection $shares): void
    {
        $existing = $purchase->shares()->get()->keyBy('id');
        $kept = $shares->pluck('id')->filter();

        $existing->reject(fn (PurchaseShare $share) => $kept->contains($share->id))->each->delete();

        $shares->each(fn (array $share) => empty($share['id'])
            ? $purchase->shares()->create(Arr::only($share, ['name', 'amount']))
            : $existing->get($share['id'])->update(Arr::only($share, ['name', 'amount'])));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Purchase $purchase): RedirectResponse
    {
        $creditCard = $purchase->creditCard;
        $purchase->delete();

        return to_route('credit-cards.show', $creditCard);
    }
}
