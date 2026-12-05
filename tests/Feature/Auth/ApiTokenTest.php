<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_logging_out_deletes_only_the_token_used(): void
    {
        $user = User::factory()->create();
        $phone = $user->createToken('Phone');
        $laptop = $user->createToken('Laptop');

        $this->withToken($phone->plainTextToken)
            ->postJson('/api/v1/logout')
            ->assertNoContent();

        $this->assertModelMissing($phone->accessToken);
        $this->assertModelExists($laptop->accessToken);

    }

    public function test_logging_out_works_without_the_id_prefix(): void
    {
        $token = User::factory()->create()->createToken('Phone');

        // Sanctum also accepts the secret alone; reading the id from the
        // header used to find nothing to delete
        [, $secret] = explode('|', $token->plainTextToken, 2);

        $this->withToken($secret)
            ->postJson('/api/v1/logout')
            ->assertNoContent();

        $this->assertModelMissing($token->accessToken);
    }

    public function test_there_is_no_user_endpoint(): void
    {
        // Nothing used it: less to attack
        $token = User::factory()->create()->createToken('Phone')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/user')->assertNotFound();
    }
}
