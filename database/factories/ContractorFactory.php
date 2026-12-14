<?php

namespace Database\Factories;

use App\Models\Contractor;
use App\Models\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Contractor> */
class ContractorFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'business_name' => fake()->company(),
            'trade' => fake()->randomElement(['Electrical', 'Plumbing', 'Carpentry']),
        ];
    }
}
