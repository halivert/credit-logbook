<?php

namespace Tests\Feature\Auth;

use App\Enums\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class ApiTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_user_endpoint_only_returns_the_whitelist(): void
    {
        $user = User::factory()->create(['subscription' => Subscription::Founder]);
        $token = $user->createToken('Phone')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/user')
            ->assertOk()
            ->assertExactJsonStructure(['id', 'name', 'username', 'email', 'email_verified_at'])
            ->assertJsonPath('id', $user->id)
            ->assertJsonPath('email', $user->email)
            ->assertJsonMissingPath('subscription')
            ->assertJsonMissingPath('two_factor_confirmed_at');
    }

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

        Auth::forgetGuards();

        $this->withToken($laptop->plainTextToken)->getJson('/api/v1/user')->assertOk();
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
}
