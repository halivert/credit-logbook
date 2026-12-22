<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Who pays part of a purchase: someone, or a fund like the
        // emergency savings. What isn't given to anyone is the default.
        // The name is written by hand and stored encrypted, like the concept
        Schema::create('purchase_shares', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('purchase_id')->constrained()->cascadeOnDelete();
            $table->text('name');
            $table->decimal('amount', 19, 4);
            // Paid so far: owed is amount − paid, all of it from the start
            $table->decimal('paid', 19, 4)->default(0);
            $table->timestamps(3);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_shares');
    }
};
