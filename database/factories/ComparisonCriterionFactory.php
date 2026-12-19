<?php

namespace Database\Factories;

use App\Enums\ComparisonCriterionType;
use App\Models\ComparisonCriterion;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ComparisonCriterion> */
class ComparisonCriterionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'property_id' => fn (array $attributes) => Project::query()->whereKey($attributes['project_id'])->value('property_id'),
            'label' => fake()->unique()->words(2, asText: true),
            'type' => ComparisonCriterionType::Text,
            'position' => fn (array $attributes) => (int) ComparisonCriterion::query()->where('project_id', $attributes['project_id'])->max('position') + 1,
        ];
    }

    public function coverage(): static
    {
        return $this->state(['type' => ComparisonCriterionType::Coverage]);
    }
}
