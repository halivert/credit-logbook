<?php

use App\AccountDeletions\AccountDeletionController;
use App\CreditCards\CreditCardController;
use App\EmailChanges\EmailChangeController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SecurityController;
use App\Invitations\InvitationController;
use App\Payments\PaymentController;
use App\Purchases\PurchaseController;
use App\Reconciliations\ReconciliationController;
use App\Savings\DispersionController;
use App\Savings\PocketController;
use App\Savings\ReplenishmentController;
use App\Savings\SavingsController;
use App\StatementImports\StatementImportController;
use App\Security\AccountRecoveryController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
    ]);
});

// Link from `php artisan user:invite` to choose a password
Route::get('/invitacion/{user}', InvitationController::class)
    ->middleware(['guest', 'signed', 'throttle:6,1'])
    ->name('invitation.accept');

// Términos de uso: Tarjetero no se conecta al banco ni hace pagos
Route::get('/terminos', fn () => Inertia::render('Terms', [
    'owner' => config('privacy.owner'),
    'email' => config('privacy.email'),
]))->name('terms');

// Aviso de privacidad (LFPDPPP)
Route::get('/privacidad', fn () => Inertia::render('Privacy', [
    'owner' => config('privacy.owner'),
    'email' => config('privacy.email'),
]))->name('privacy');

// How to report a vulnerability (RFC 9116). Expires is required and must be
// under a year away; made on each request, it never goes stale.
Route::get('/.well-known/security.txt', function () {
    abort_unless($contact = config('security.contact'), 404);

    $lines = [
        'Contact: '.(str_contains($contact, ':') ? $contact : "mailto:{$contact}"),
        'Expires: '.now()->utc()->addMonths(6)->startOfDay()->format('Y-m-d\TH:i:s\Z'),
        'Preferred-Languages: es, en',
        'Canonical: '.url('/.well-known/security.txt'),
    ];

    return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=utf-8']);
})->name('security.txt');

// Links from the emails: confirming a new address, "not me" in the security
// alerts, cancelling a deletion. Opened anywhere, signed in or not. They ask
// first and act on POST (mail scanners open links).
Route::middleware(['signed', 'throttle:6,1'])->group(function () {
    Route::get('/correo/confirmar/{user}', [EmailChangeController::class, 'show'])
        ->name('email-change.confirm');

    Route::post('/correo/confirmar/{user}', [EmailChangeController::class, 'confirm'])
        ->name('email-change.confirm.store');

    // "Not me" in the security alerts
    Route::get('/cuenta/no-fui-yo/{user}', [AccountRecoveryController::class, 'show'])
        ->name('account-recovery.show');

    Route::post('/cuenta/no-fui-yo/{user}', [AccountRecoveryController::class, 'store'])
        ->name('account-recovery.store');

    // From the email of a requested deletion; asks first too
    Route::get('/cuenta/no-borrar/{user}', [AccountDeletionController::class, 'show'])
        ->name('account-deletion.cancel');

    Route::post('/cuenta/no-borrar/{user}', [AccountDeletionController::class, 'cancel'])
        ->name('account-deletion.cancel.store');
});

// URLs in Spanish (without accents, they break when copied); route names
// stay in English like the rest of the code.
Route::resourceVerbs([
    'create' => 'crear',
    'edit' => 'editar',
]);

// auth.session: changing or resetting the password closes the other sessions
Route::middleware(['auth', 'auth.session'])->group(function () {
    /**
     * Profile
     */
    Route::get('/perfil', [ProfileController::class, 'edit'])
        ->name('profile.edit');

    Route::patch('/perfil', [ProfileController::class, 'update'])
        ->name('profile.update');

    Route::delete('/perfil', [ProfileController::class, 'destroy'])
        ->name('profile.destroy');

    Route::delete('/perfil/correo', [EmailChangeController::class, 'cancel'])
        ->name('email-change.cancel');

    Route::delete('/perfil/borrado', [AccountDeletionController::class, 'destroy'])
        ->name('account-deletion.destroy');

    Route::get('/perfil/seguridad', [SecurityController::class, 'edit'])
        ->middleware('password.confirm')
        ->name('profile.security');

    /**
     * Credit Cards
     */
    Route::resource('tarjetas', CreditCardController::class)
        ->names('credit-cards')
        ->parameters(['tarjetas' => 'creditCard']);

    /**
     * Purchases
     */
    Route::resource('tarjetas.compras', PurchaseController::class)
        ->only(['create', 'store', 'edit', 'update', 'destroy'])
        ->parameters(['tarjetas' => 'creditCard', 'compras' => 'purchase'])
        ->names([
            'create' => 'credit-cards.purchases.create',
            'store' => 'credit-cards.purchases.store',
            'edit' => 'purchases.edit',
            'update' => 'purchases.update',
            'destroy' => 'purchases.destroy',
        ])
        ->shallow();

    /**
     * Reconciling with the bank's statement
     */
    Route::get('/tarjetas/{creditCard}/conciliacion', [ReconciliationController::class, 'show'])
        ->name('credit-cards.reconciliation.show');

    Route::put('/tarjetas/{creditCard}/conciliacion', [ReconciliationController::class, 'update'])
        ->name('credit-cards.reconciliation.update');

    Route::post('/compras/{purchase}/siguiente-corte', [ReconciliationController::class, 'moveToNextPeriod'])
        ->name('purchases.next-period');

    Route::post('/tarjetas/{creditCard}/ajustes', [ReconciliationController::class, 'storeAdjustment'])
        ->name('credit-cards.adjustments.store');

    Route::delete('/ajustes/{adjustment}', [ReconciliationController::class, 'destroyAdjustment'])
        ->name('adjustments.destroy');

    /**
     * Importing a statement turned into CSV by the person's own AI assistant
     */
    Route::get('/tarjetas/{creditCard}/importar', [StatementImportController::class, 'create'])
        ->name('credit-cards.statement-import.create');

    Route::post('/tarjetas/{creditCard}/importar', [StatementImportController::class, 'store'])
        ->name('credit-cards.statement-import.store');

    /**
     * Payments
     */
    Route::resource('tarjetas.pagos', PaymentController::class)
        ->only(['create', 'store'])
        ->parameters(['tarjetas' => 'creditCard'])
        ->names([
            'create' => 'credit-cards.payments.create',
            'store' => 'credit-cards.payments.store',
        ]);

    /**
     * Savings: what's set aside to pay the cards
     */
    Route::get('/guardado', [SavingsController::class, 'index'])
        ->name('savings.index');

    Route::put('/guardado/{purchase}', [SavingsController::class, 'update'])
        ->name('savings.update');

    /**
     * Owed to the savings pockets without a card charge
     */
    Route::post('/guardado/por-reponer', [ReplenishmentController::class, 'store'])
        ->name('replenishments.store');

    Route::put('/guardado/por-reponer/{replenishment}', [ReplenishmentController::class, 'update'])
        ->name('replenishments.update');

    Route::delete('/guardado/por-reponer/{replenishment}', [ReplenishmentController::class, 'destroy'])
        ->name('replenishments.destroy');

    /**
     * Savings pockets: how much each has, and how a payment is split
     */
    Route::get('/dispersion', [DispersionController::class, 'index'])
        ->name('dispersion.index');

    Route::post('/dispersion/apartados', [PocketController::class, 'store'])
        ->name('pockets.store');

    Route::put('/dispersion/apartados/{pocket}', [PocketController::class, 'update'])
        ->name('pockets.update');

    Route::delete('/dispersion/apartados/{pocket}', [PocketController::class, 'destroy'])
        ->name('pockets.destroy');
});
