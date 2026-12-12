<?php

namespace Database\Factories;

use App\Models\Business;
use App\Models\Product;
use App\Models\SalesRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SalesRecord>
 */
class SalesRecordFactory extends Factory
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
            'sold_on' => today()->toDateString(),
            'quantity' => 1,
            'unit_price' => 15000,
            'unit_cost' => 10000,
            'is_paid' => true,
        ];
    }
}
