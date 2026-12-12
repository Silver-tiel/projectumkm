<?php

namespace Database\Factories;

use App\Models\Business;
use App\Models\Suggestion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Suggestion>
 */
class SuggestionFactory extends Factory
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
            'analysis_type' => 'capital_status',
            'status' => Suggestion::STATUS_PENDING,
            'body' => 'Tinjau kembali catatan kas sebelum mengambil keputusan.',
            'result' => [],
            'user_note' => null,
            'decided_at' => null,
        ];
    }
}
