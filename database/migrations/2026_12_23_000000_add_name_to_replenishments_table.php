<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Who pays it back, like a part of a purchase; empty is the default.
        // Encrypted: a text, not a string
        Schema::table('replenishments', function (Blueprint $table) {
            $table->text('name')->nullable()->after('concept');
        });
    }

    public function down(): void
    {
        Schema::table('replenishments', function (Blueprint $table) {
            $table->dropColumn('name');
        });
    }
};
