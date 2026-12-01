<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Savings pockets at the bank where the money to pay the cards is
        // kept: only how much each has now, typed in from the bank
        Schema::create('pockets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->decimal('balance', 19, 4)->default(0);
            $table->timestamps(3);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pockets');
    }
};
