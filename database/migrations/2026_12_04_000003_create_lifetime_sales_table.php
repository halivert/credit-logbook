<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Each Lifetime sold. Kept when the account is deleted (user_id goes
        // null), so a seat sold stays sold and the price never goes back down;
        // a refund deletes the row and frees it
        Schema::create('lifetime_sales', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            // One of the first seats: founder price and badge
            $table->boolean('founder_price')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lifetime_sales');
    }
};
