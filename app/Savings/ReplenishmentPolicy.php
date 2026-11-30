<?php

namespace App\Savings;

use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Auth\Access\Response;

class ReplenishmentPolicy
{
    use HandlesAuthorization;

    public function update(User $user, Replenishment $replenishment): Response
    {
        return $replenishment->user()->is($user)
            ? $this->allow()
            : $this->denyAsNotFound();
    }

    public function delete(User $user, Replenishment $replenishment): Response
    {
        return $this->update($user, $replenishment);
    }
}
