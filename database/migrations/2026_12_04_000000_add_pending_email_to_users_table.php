<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A new email waits here until it's confirmed: until then the
        // current one keeps signing in and getting the reset links
        Schema::table('users', function (Blueprint $table) {
            $table->string('pending_email')->nullable()->after('email');

            // The last "not me": when, and when the change it came from was
            // asked for (see EmailChange::notMeIsValid)
            $table->timestamp('email_reverted_at', 3)->nullable()->after('pending_email');
            $table->timestamp('email_reverted_request_at', 3)->nullable()->after('email_reverted_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['pending_email', 'email_reverted_at', 'email_reverted_request_at']);
        });
    }
};
