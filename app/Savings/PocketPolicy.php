<?php

namespace App\Savings;

use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Auth\Access\Response;

class PocketPolicy
{
    use HandlesAuthorization;

    public function update(User $user, Pocket $pocket): Response
    {
        return $pocket->user()->is($user)
            ? $this->allow()
            : $this->denyAsNotFound();
    }

    public function delete(User $user, Pocket $pocket): Response
    {
        return $this->update($user, $pocket);
    }
}
