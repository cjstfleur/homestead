<?php

namespace Database\Factories;

use App\Enums\Currency;
use App\Models\Quote;
use App\Models\QuoteVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<QuoteVersion> */
class QuoteVersionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'quote_id' => Quote::factory(),
            'version' => 1,
            'amount_minor' => fake()->numberBetween(10000, 2000000),
            'currency' => Currency::Usd,
            'received_on' => today()->toDateString(),
        ];
    }
}
