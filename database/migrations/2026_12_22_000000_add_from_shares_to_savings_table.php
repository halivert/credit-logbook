<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Of the amount, what was saved when someone paid their part: only
        // that is taken back when their payment is unticked
        Schema::table('savings', function (Blueprint $table) {
            $table->decimal('from_shares', 19, 4)->default(0)->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('savings', function (Blueprint $table) {
            $table->dropColumn('from_shares');
        });
    }
};
