<?php

namespace Database\Factories;

use App\Models\Property;
use App\Models\Task;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Task> */
class TaskFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'title' => fake()->words(4, asText: true),
        ];
    }
}
