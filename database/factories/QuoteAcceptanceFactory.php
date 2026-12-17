<?php

namespace Database\Factories;

use App\Models\Quote;
use App\Models\QuoteAcceptance;
use App\Models\QuoteVersion;
use App\Models\WorkPackage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Records an acceptance without making it a package's current commitment; use
 * WorkPackage::commit() for that.
 *
 * @extends Factory<QuoteAcceptance>
 */
class QuoteAcceptanceFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'quote_version_id' => QuoteVersion::factory(),
            'quote_id' => fn (array $attributes) => QuoteVersion::query()->whereKey($attributes['quote_version_id'])->value('quote_id'),
            'project_id' => fn (array $attributes) => Quote::query()->whereKey($attributes['quote_id'])->value('project_id'),
            'work_package_id' => fn (array $attributes) => WorkPackage::factory()->create(['project_id' => $attributes['project_id']])->id,
            'accepted_at' => now(),
        ];
    }
}
