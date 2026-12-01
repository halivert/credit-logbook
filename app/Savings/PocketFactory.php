<?php

namespace App\Savings;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Pocket>
 */
class PocketFactory extends Factory
{
    protected $model = Pocket::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->firstName(),
            'balance' => fake()->randomFloat(2, 0, 20000),
        ];
    }
}
