<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // When a requested deletion happens (accounts:delete); until then it
        // can be cancelled
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('delete_at', 3)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('delete_at');
        });
    }
};
