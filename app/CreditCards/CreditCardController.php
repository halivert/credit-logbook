<?php

namespace App\CreditCards;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class CreditCardController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(CreditCard::class);
    }

    /**
     * Display a listing of the resource.
     */
    public function index(): Response
    {
        $creditCards = CreditCard::query()
            ->where('user_id', auth()->user()->id)
            ->paginate(10);

        $writable = auth()->user()->writableCreditCardIds();

        $creditCards->getCollection()->each(fn (CreditCard $creditCard) => $creditCard
            ->append(['balance_used', 'available_credit', 'current_statement'])
            ->setAttribute('read_only', $writable !== null && ! $writable->contains($creditCard->id)));

        return Inertia::render('CreditCards/Index', [
            'creditCards' => $creditCards,
            'cardLimit' => auth()->user()->plan()->cardLimit(),
            'canAddCreditCard' => auth()->user()->canAddCreditCard(),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): Response
    {
        return Inertia::render('CreditCards/Edit');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreCreditCardRequest $request): RedirectResponse
    {
        $attrs = $request->validated();

        $request->user()->creditCards()->create($attrs);

        return to_route('credit-cards.index');
    }

    /**
     * Display the specified resource.
     */
    public function show(CreditCard $creditCard): Response
    {
        $purchases = $creditCard->purchases()
            ->whereNull('installment_count')
            ->orderBy('date', 'desc')
            ->orderBy('created_at', 'desc')
            ->simplePaginate(20);

        // Those with installments still to be billed
        $installmentPurchases = $creditCard->purchases()
            ->whereNotNull('installment_count')
            ->orderBy('date', 'desc')
            ->get()
            ->filter(fn ($purchase) => $purchase->remaining_installments > 0)
            ->values();

        return Inertia::render('CreditCards/Show', [
            'creditCard' => $creditCard->append(['balance_used', 'available_credit', 'current_statement']),
            'readOnly' => $creditCard->isReadOnly(),
            'cardLimit' => $creditCard->user->plan()->cardLimit(),
            'purchases' => $purchases,
            'installmentPurchases' => $installmentPurchases,
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(CreditCard $creditCard): Response
    {
        return Inertia::render('CreditCards/Edit', [
            'creditCard' => $creditCard,
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateCreditCardRequest $request, CreditCard $creditCard): RedirectResponse
    {
        $attrs = $request->validated();

        $creditCard->update($attrs);

        return to_route('credit-cards.show', $creditCard);
    }

    /**
     * Deleted for good: it's the person's data, nothing is kept. Purchases,
     * payments and reconciliations go with it (the foreign keys cascade).
     */
    public function destroy(CreditCard $creditCard): RedirectResponse
    {
        $creditCard->forceDelete();

        return to_route('credit-cards.index');
    }
}
