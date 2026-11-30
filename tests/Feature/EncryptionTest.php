<?php

namespace Tests\Feature;

use App\CreditCards\CreditCard;
use App\Purchases\Purchase;
use App\Reconciliations\Adjustment;
use App\Savings\Pocket;
use App\Savings\Replenishment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What people write in their own words, and their savings, isn't readable
 * in the database (a leaked dump) without the APP_KEY.
 */
class EncryptionTest extends TestCase
{
    use RefreshDatabase;

    private function assertEncrypted(Model $model, string $column, string $plain): void
    {
        $stored = DB::table($model->getTable())->where('id', $model->getKey())->value($column);

        $this->assertStringNotContainsString($plain, $stored);
        $this->assertSame($plain, (string) $model->fresh()->{$column});
    }

    #[Test]
    public function names_and_concepts_are_stored_encrypted(): void
    {
        $creditCard = CreditCard::factory()->create(['name' => 'Nu Vere']);
        $purchase = Purchase::factory()->for($creditCard)->create(['concept' => 'Médico (Chinita)']);
        $replenishment = Replenishment::factory()->create(['concept' => 'Tenencia (Fidel)']);
        $pocket = Pocket::factory()->create(['name' => 'Apartado Vere']);

        $this->assertEncrypted($creditCard, 'name', 'Nu Vere');
        $this->assertEncrypted($purchase, 'concept', 'Médico (Chinita)');
        $this->assertEncrypted($replenishment, 'concept', 'Tenencia (Fidel)');
        $this->assertEncrypted($pocket, 'name', 'Apartado Vere');
    }

    #[Test]
    public function an_adjustment_concept_is_stored_encrypted(): void
    {
        $adjustment = Adjustment::factory()->create(['concept' => 'Comisión anual']);

        $this->assertEncrypted($adjustment, 'concept', 'Comisión anual');
    }

    #[Test]
    public function a_pockets_balance_is_stored_encrypted_and_read_with_two_decimals(): void
    {
        $pocket = Pocket::factory()->create(['balance' => 8123.5]);

        $this->assertEncrypted($pocket, 'balance', '8123.50');
    }
}
