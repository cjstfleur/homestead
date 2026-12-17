<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\WorkPackage;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<WorkPackage> */
class WorkPackageFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'property_id' => fn (array $attributes) => Project::query()->whereKey($attributes['project_id'])->value('property_id'),
            'name' => fake()->unique()->words(2, asText: true),
        ];
    }
}
