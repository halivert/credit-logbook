<?php

namespace App\Auth;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Looking up an account that doesn't exist takes as long as one that does,
 * so response times don't tell which emails have an account.
 *
 * With an account, signing in checks the password and asking for a reset
 * link hashes a token: one bcrypt operation each (~300 ms at cost 12),
 * longer than the timebox Laravel and Fortify put around them (200 ms).
 * Without one, nothing was hashed. Now a missing account checks against a
 * dummy hash: the same bcrypt work.
 */
class TimingSafeUserProvider extends EloquentUserProvider
{
    public function retrieveByCredentials(#[\SensitiveParameter] array $credentials)
    {
        $user = parent::retrieveByCredentials($credentials);

        if ($user === null) {
            $this->hasher->check($credentials['password'] ?? Str::random(40), $this->dummyHash());
        }

        return $user;
    }

    /**
     * Made with the current hashing settings, so it costs the same as a real
     * one, and cached so making it doesn't add time to one of the requests.
     */
    private function dummyHash(): string
    {
        $key = 'auth:dummy-hash:'.config('hashing.driver').':'.config('hashing.bcrypt.rounds');

        return Cache::rememberForever($key, fn () => $this->hasher->make(Str::random(40)));
    }
}
