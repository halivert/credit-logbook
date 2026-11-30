<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Money set aside (in a savings pocket at the bank) for what a
        // purchase charges at a closing: once for a single payment, each
        // closing for installments
        Schema::create('savings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('purchase_id')->constrained()->cascadeOnDelete();
            $table->date('closing_date');
            // Up to what the purchase charges at that closing
            $table->decimal('amount', 19, 4);
            $table->timestamps(3);

            $table->unique(['purchase_id', 'closing_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('savings');
    }
};
