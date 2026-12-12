<?php

namespace Database\Factories;

use App\Models\Business;
use App\Models\Product;
use App\Models\StockCount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockCount>
 */
class StockCountFactory extends Factory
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
            'product_id' => Product::factory(),
            'counted_on' => today()->toDateString(),
            'quantity' => 20,
        ];
    }
}
