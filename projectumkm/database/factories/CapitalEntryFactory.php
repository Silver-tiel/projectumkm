<?php

namespace Database\Factories;

use App\Models\Business;
use App\Models\CapitalEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CapitalEntry>
 */
class CapitalEntryFactory extends Factory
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
            'occurred_on' => today()->toDateString(),
            'entry_type' => 'contribution',
            'amount' => 100000,
            'note' => null,
        ];
    }
}
