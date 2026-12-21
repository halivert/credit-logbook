<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Part of a purchase someone else pays: what isn't given to anyone
        // is the card holder's. The name is written by hand and stored
        // encrypted, like the concept
        Schema::create('purchase_shares', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('purchase_id')->constrained()->cascadeOnDelete();
            $table->text('name');
            $table->decimal('amount', 19, 4);
            $table->timestamps(3);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_shares');
    }
};
