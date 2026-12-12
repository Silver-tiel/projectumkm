<?php

namespace Database\Factories;

use App\Models\Business;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Business>
 */
class BusinessFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->company(),
            'business_type' => 'Warung',
            'regency_city' => 'Kabupaten Jember',
            'district' => 'Sumbersari',
            'competitive_advantage' => null,
            'buyer_type' => null,
            'initial_capital' => 1000000,
            'overstock_days' => 30,
        ];
    }
}
