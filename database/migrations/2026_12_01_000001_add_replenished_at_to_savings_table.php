<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Saved after its closing was already paid: put back in the pockets
        Schema::table('savings', function (Blueprint $table) {
            $table->timestamp('replenished_at', 3)->nullable()->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('savings', function (Blueprint $table) {
            $table->dropColumn('replenished_at');
        });
    }
};
