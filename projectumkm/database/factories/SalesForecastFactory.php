<?php

namespace Database\Factories;

use App\Models\Business;
use App\Models\Product;
use App\Models\SalesForecast;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SalesForecast>
 */
class SalesForecastFactory extends Factory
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
            'period_start' => today()->toDateString(),
            'period_end' => today()->addDays(6)->toDateString(),
            'projected_units' => 20,
        ];
    }
}
