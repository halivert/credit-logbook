<?php

use App\Support\Casts\EncryptedMoney;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What says the most about someone is written in their own words (a
 * purchase called "Médico", a pocket with their name) and their total
 * savings: stored encrypted with the APP_KEY, like the card limit, so a
 * leaked dump doesn't show them. Nothing filters or sorts by them in SQL.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'credit_cards' => ['name'],
        'purchases' => ['concept'],
        'adjustments' => ['concept'],
        'replenishments' => ['concept'],
        'pockets' => ['name', 'balance'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            Schema::table($table, function (Blueprint $table) use ($columns) {
                foreach ($columns as $column) {
                    $table->text($column)->change();
                }
            });

            $this->rewrite($table, $columns, fn (string $column, string $value) => Crypt::encryptString(
                $column === 'balance' ? EncryptedMoney::format($value) : $value
            ));
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            $this->rewrite($table, $columns, fn (string $column, string $value) => Crypt::decryptString($value));

            Schema::table($table, function (Blueprint $table) use ($columns) {
                foreach ($columns as $column) {
                    $column === 'balance'
                        ? $table->decimal($column, 19, 4)->default(0)->change()
                        : $table->string($column)->change();
                }
            });
        }
    }

    private function rewrite(string $table, array $columns, Closure $transform): void
    {
        DB::table($table)->select(['id', ...$columns])->chunkById(500, function ($rows) use ($table, $columns, $transform) {
            foreach ($rows as $row) {
                $values = [];

                foreach ($columns as $column) {
                    if ($row->{$column} !== null) {
                        $values[$column] = $transform($column, (string) $row->{$column});
                    }
                }

                DB::table($table)->where('id', $row->id)->update($values);
            }
        });
    }
};
