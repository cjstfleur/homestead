<?php

namespace Database\Factories;

use App\Models\ComparisonCriterion;
use App\Models\ComparisonValue;
use App\Models\Quote;
use App\Models\QuoteVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ComparisonValue> */
class ComparisonValueFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'comparison_criterion_id' => ComparisonCriterion::factory(),
            'project_id' => fn (array $attributes) => ComparisonCriterion::query()->whereKey($attributes['comparison_criterion_id'])->value('project_id'),
            'quote_version_id' => fn (array $attributes) => Quote::factory()->priced()->create(['project_id' => $attributes['project_id']])->current_version_id,
            'quote_id' => fn (array $attributes) => QuoteVersion::query()->whereKey($attributes['quote_version_id'])->value('quote_id'),
            'value' => fake()->sentence(3),
        ];
    }
}
