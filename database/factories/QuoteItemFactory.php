<?php

namespace Database\Factories;

use App\Models\QuoteItem;
use App\Models\QuoteVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<QuoteItem> */
class QuoteItemFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'quote_version_id' => QuoteVersion::factory(),
            'position' => 1,
            'description' => fake()->sentence(3),
            'amount_minor' => fake()->numberBetween(1000, 200000),
        ];
    }
}
