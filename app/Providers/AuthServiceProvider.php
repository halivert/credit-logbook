<?php

namespace App\Providers;

use App\Auth\TimingSafeUserProvider;
use App\CreditCards\CreditCard;
use App\CreditCards\CreditCardPolicy;
use App\Payments\Payment;
use App\Payments\PaymentPolicy;
use App\Purchases\Purchase;
use App\Purchases\PurchasePolicy;
use App\Savings\Pocket;
use App\Savings\PocketPolicy;
use App\Savings\Replenishment;
use App\Savings\ReplenishmentPolicy;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Auth;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        CreditCard::class => CreditCardPolicy::class,
        Purchase::class => PurchasePolicy::class,
        Payment::class => PaymentPolicy::class,
        Replenishment::class => ReplenishmentPolicy::class,
        Pocket::class => PocketPolicy::class,
    ];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        // Missing accounts take as long as existing ones (user enumeration)
        Auth::provider('timing-safe-eloquent', fn ($app, array $config) => new TimingSafeUserProvider(
            $app['hash'],
            $config['model'],
        ));

        // A session closed by a new password goes to sign in again, instead
        // of an empty 401: the person knows they had one.
        AuthenticateSession::redirectUsing(fn () => route('login'));
    }
}
