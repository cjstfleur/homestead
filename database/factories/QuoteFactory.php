<?php

namespace Database\Factories;

use App\Enums\QuoteStatus;
use App\Models\Contractor;
use App\Models\Project;
use App\Models\Quote;
use App\Models\QuoteVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Quote> */
class QuoteFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'property_id' => fn (array $attributes) => Project::query()->whereKey($attributes['project_id'])->value('property_id'),
            'contractor_id' => fn (array $attributes) => Contractor::factory()->create(['property_id' => $attributes['property_id']])->id,
            'title' => fake()->words(3, asText: true),
            'status' => QuoteStatus::Requested,
            'requested_on' => today()->toDateString(),
        ];
    }

    /**
     * Record a first priced version and make it current.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function priced(int $amountMinor = 100000, array $attributes = []): static
    {
        return $this->state(['status' => QuoteStatus::Received])
            ->afterCreating(function (Quote $quote) use ($amountMinor, $attributes): void {
                $version = QuoteVersion::factory()->for($quote)->create([
                    'amount_minor' => $amountMinor,
                    'currency' => $quote->property->currency,
                    ...$attributes,
                ]);
                $quote->forceFill(['current_version_id' => $version->id])->save();
            });
    }
}
