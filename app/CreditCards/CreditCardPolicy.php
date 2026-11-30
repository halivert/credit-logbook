<?php

namespace App\CreditCards;

use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Auth\Access\Response;

class CreditCardPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): Response
    {
        return $user->exists ? $this->allow() : $this->denyAsNotFound();
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, CreditCard $creditCard): Response
    {
        return $creditCard->user->is($user)
            ? $this->allow()
            : $this->denyAsNotFound();
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): Response
    {
        if (! $user->exists) {
            return $this->denyAsNotFound();
        }

        return $user->canAddCreditCard()
            ? $this->allow()
            : $this->deny(self::limitMessage($user));
    }

    /**
     * Determine whether the user can update the model.
     */
    /**
     * Also what purchases, payments and reconciliations of the card check.
     */
    public function update(User $user, CreditCard $creditCard): Response
    {
        if (! $creditCard->user->is($user)) {
            return $this->denyAsNotFound();
        }

        return $creditCard->isReadOnly()
            ? $this->deny(self::limitMessage($user).' Esta tarjeta es de solo lectura.')
            : $this->allow();
    }

    public static function limitMessage(User $user): string
    {
        return "Tu plan incluye {$user->plan()->cardLimit()} tarjetas.";
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, CreditCard $creditCard): Response
    {
        return $creditCard->user->is($user)
            ? $this->allow()
            : $this->denyAsNotFound();
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, CreditCard $creditCard): Response
    {
        return $creditCard->user->is($user)
            ? $this->allow()
            : $this->denyAsNotFound();
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, CreditCard $creditCard): Response
    {
        return $creditCard->user->is($user)
            ? $this->allow()
            : $this->denyAsNotFound();
    }
}
