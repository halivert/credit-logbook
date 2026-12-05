<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Each Lifetime sold. Never deleted: kept when the account is deleted
        // (user_id goes null) or refunded, so a seat sold stays sold and the
        // price never goes back down
        Schema::create('lifetime_sales', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            // One of the first seats: founder price and badge
            $table->boolean('founder_price')->index();
            // Refunded (or charged back): the account loses the plan, the
            // seat stays taken
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lifetime_sales');
    }
};
