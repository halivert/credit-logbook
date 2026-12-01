<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Money owed to the savings pockets that no card charge explains:
        // a transfer paid from them, or what's left of an old debt
        Schema::create('replenishments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('concept');
            $table->decimal('amount', 19, 4);
            // Put back so far, up to the amount
            $table->decimal('repaid', 19, 4)->default(0);
            // When it was put back in full; it stays as history
            $table->timestamp('repaid_at', 3)->nullable();
            $table->timestamps(3);

            $table->index(['user_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('replenishments');
    }
};
