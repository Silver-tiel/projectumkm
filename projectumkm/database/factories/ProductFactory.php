<?php

namespace Database\Factories;

use App\Models\Business;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'name' => fake()->unique()->word(),
            'unit' => 'pcs',
            'cost_price' => 10000,
            'selling_price' => 15000,
            'opening_stock' => 20,
            'in_transit_quantity' => 0,
            'in_transit_days' => null,
            'lead_time_days' => 3,
            'safety_stock' => 5,
            'order_interval_days' => 7,
            'pack_size' => 1,
            'prices_as_of' => today()->toDateString(),
        ];
    }
}
