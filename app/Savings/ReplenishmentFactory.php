<?php

namespace App\Savings;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Replenishment>
 */
class ReplenishmentFactory extends Factory
{
    protected $model = Replenishment::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'date' => fake()->dateTimeThisYear('today')->format('Y-m-d'),
            'concept' => fake()->sentence(3),
            'amount' => fake()->randomFloat(2, 1, 5000),
        ];
    }
}
