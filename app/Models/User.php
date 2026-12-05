<?php

namespace App\Models;

use App\CreditCards\CreditCard;
use App\Enums\Subscription;
use App\Notifications\ResetPassword;
use App\Plans\LifetimeSale;
use App\Savings\Pocket;
use App\Savings\Replenishment;
use App\Security\SecurityEvent;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

class User extends Authenticatable implements PasskeyUser
{
    use HasFactory, HasUuids, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * What reaches the browser about the signed in user (shared by
     * HandleInertiaRequests on every page): a whitelist.
     *
     * @var list<string>
     */
    public const PUBLIC_ATTRIBUTES = [
        'id',
        'name',
        'username',
        'email',
        'email_verified_at',
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'username',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'recovered_at' => 'datetime',
        'recovered_alert_at' => 'datetime',
        'delete_at' => 'datetime',
        'password' => 'hashed',
        'subscription' => Subscription::class,
    ];

    /**
     * The model's default values for attributes.
     *
     * @var array
     */
    protected $attributes = [
        'subscription' => Subscription::Free,
    ];

    /**
     * Stored in lowercase: sign in lowercases what's typed too.
     */
    protected function email(): Attribute
    {
        return Attribute::set(fn (?string $email) => $email === null ? null : Str::lower($email));
    }

    /**
     * Queued (see App\Notifications\ResetPassword) and limited per account
     * and per day (config auth.reset_emails). Over a limit it isn't sent, but
     * the page answers the same, so it doesn't tell whether the account exists.
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $limits = config('auth.reset_emails');

        $sent = RateLimiter::attempt("reset-email:{$this->id}", $limits['per_account_per_hour'], fn () => true, 3600)
            && RateLimiter::attempt('reset-email', $limits['per_day'], function () use ($token) {
                $this->notify(new ResetPassword($token));

                return true;
            }, 86400);

        if (! $sent) {
            Log::warning('Reset password email not sent: limit reached', ['user' => $this->id]);
        }
    }

    public function securityEvents(): HasMany
    {
        return $this->hasMany(SecurityEvent::class);
    }

    /** Every Lifetime they bought, refunded ones included */
    public function lifetimeSales(): HasMany
    {
        return $this->hasMany(LifetimeSale::class);
    }

    /** The Lifetime they have now: not refunded */
    public function lifetimeSale(): HasOne
    {
        return $this->hasOne(LifetimeSale::class)->whereNull('refunded_at')->latestOfMany();
    }

    /** Bought Lifetime at the founder price: one of the first seats */
    public function isLifetimeFounder(): bool
    {
        return $this->plan() === Subscription::Lifetime
            && (bool) $this->lifetimeSale?->founder_price;
    }

    public function creditCards(): HasMany
    {
        return $this->hasMany(CreditCard::class);
    }

    /** The column may be null on accounts from before the plans */
    public function plan(): Subscription
    {
        return $this->subscription ?? Subscription::Free;
    }

    public function canAddCreditCard(): bool
    {
        $limit = $this->plan()->cardLimit();

        return $limit === null || $this->creditCards()->count() < $limit;
    }

    /**
     * Over the plan's limit, the oldest cards can still be written to; the
     * rest are read-only (seen and deleted, nothing added or changed). So
     * nothing is lost when someone goes back to the free plan.
     *
     * @return Collection<int, string>|null null when all can
     */
    public function writableCreditCardIds(): ?Collection
    {
        $limit = $this->plan()->cardLimit();

        if ($limit === null) {
            return null;
        }

        return $this->creditCards()
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');
    }

    public function pockets(): HasMany
    {
        return $this->hasMany(Pocket::class);
    }

    public function replenishments(): HasMany
    {
        return $this->hasMany(Replenishment::class);
    }
}
