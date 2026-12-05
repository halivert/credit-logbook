<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * Deletes the accounts whose deletion was asked for a week ago (see
 * App\AccountDeletions\AccountDeletion). Their data goes with them
 * (foreign keys cascade).
 */
class DeleteAccountsCommand extends Command
{
    protected $signature = 'accounts:delete';

    protected $description = 'Delete the accounts whose deletion is due';

    public function handle(): int
    {
        $deleted = 0;

        User::query()
            ->whereNotNull('delete_at')
            ->where('delete_at', '<=', now())
            ->each(function (User $user) use (&$deleted) {
                $user->delete();
                $deleted++;
            });

        $this->components->info("Cuentas borradas: {$deleted}");

        return self::SUCCESS;
    }
}
