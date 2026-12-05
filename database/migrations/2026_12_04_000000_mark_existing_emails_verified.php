<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The data now asks for a verified email. Every account so far was
     * created by the admin (user:invite, registration closed), who vouched
     * for its address: they keep working as before.
     */
    public function up(): void
    {
        DB::table('users')
            ->whereNull('email_verified_at')
            ->update(['email_verified_at' => DB::raw('COALESCE(created_at, CURRENT_TIMESTAMP)')]);
    }

    public function down(): void
    {
        // Which ones were marked here isn't known; nothing to undo
    }
};
