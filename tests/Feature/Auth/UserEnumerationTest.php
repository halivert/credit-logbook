<?php

namespace Tests\Feature\Auth;

use App\Auth\TimingSafeUserProvider;
use App\Models\User;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A missing account must cost the same bcrypt work as an existing one, so
 * response times don't reveal which emails have an account.
 */
class UserEnumerationTest extends TestCase
{
    use RefreshDatabase;

    private function provider(Hasher $hasher): TimingSafeUserProvider
    {
        return new TimingSafeUserProvider($hasher, User::class);
    }

    #[Test]
    public function the_app_signs_in_through_the_timing_safe_provider(): void
    {
        $this->assertInstanceOf(TimingSafeUserProvider::class, Auth::guard('web')->getProvider());
    }

    #[Test]
    public function a_missing_account_checks_the_password_against_a_dummy_hash(): void
    {
        $hasher = Mockery::mock(Hasher::class);
        $hasher->shouldReceive('make')->once()->andReturn('dummy-hash');
        $hasher->shouldReceive('check')->once()->with('su-contraseña', 'dummy-hash')->andReturnFalse();

        $user = $this->provider($hasher)->retrieveByCredentials([
            'email' => 'nadie@example.com',
            'password' => 'su-contraseña',
        ]);

        $this->assertNull($user);
    }

    #[Test]
    public function asking_for_a_reset_link_for_a_missing_account_also_hashes(): void
    {
        $hasher = Mockery::mock(Hasher::class);
        $hasher->shouldReceive('make')->once()->andReturn('dummy-hash');
        $hasher->shouldReceive('check')->once()->andReturnFalse();

        $this->assertNull($this->provider($hasher)->retrieveByCredentials(['email' => 'nadie@example.com']));
    }

    #[Test]
    public function an_existing_account_is_left_to_the_real_password_check(): void
    {
        User::factory()->create(['email' => 'ana@example.com']);

        $hasher = Mockery::mock(Hasher::class);
        $hasher->shouldNotReceive('check');
        $hasher->shouldNotReceive('make');

        $user = $this->provider($hasher)->retrieveByCredentials([
            'email' => 'ana@example.com',
            'password' => 'lo-que-sea',
        ]);

        $this->assertSame('ana@example.com', $user->email);
    }

    #[Test]
    public function the_dummy_hash_is_made_once(): void
    {
        $hasher = Mockery::mock(Hasher::class);
        $hasher->shouldReceive('make')->once()->andReturn('dummy-hash');
        $hasher->shouldReceive('check')->twice()->andReturnFalse();

        $provider = $this->provider($hasher);
        $provider->retrieveByCredentials(['email' => 'uno@example.com', 'password' => 'x']);
        $provider->retrieveByCredentials(['email' => 'dos@example.com', 'password' => 'x']);
    }

    #[Test]
    public function signing_in_still_works(): void
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasNoErrors();

        $this->assertAuthenticatedAs($user);
    }
}
