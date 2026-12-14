<?php

namespace Database\Factories;

use App\Enums\Currency;
use App\Models\Project;
use App\Models\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Project> */
class ProjectFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'title' => fake()->words(3, asText: true),
            'currency' => Currency::Usd,
        ];
    }
}
