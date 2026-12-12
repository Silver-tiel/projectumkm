<?php

namespace Database\Factories;

use App\Models\Business;
use App\Models\InventoryBatch;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InventoryBatch>
 */
class InventoryBatchFactory extends Factory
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
            'batch_code' => null,
            'quantity' => 5,
            'expires_on' => today()->addMonth()->toDateString(),
        ];
    }
}
