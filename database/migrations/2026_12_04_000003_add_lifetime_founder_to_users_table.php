<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lifetime bought at the founder price, one of the first seats: they
        // keep the founder badge
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('lifetime_founder')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('lifetime_founder');
        });
    }
};
