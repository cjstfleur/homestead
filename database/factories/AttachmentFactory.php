<?php

namespace Database\Factories;

use App\Models\Attachment;
use App\Models\Contractor;
use App\Models\Project;
use App\Models\Quote;
use App\Models\QuoteVersion;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Attachment> */
class AttachmentFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'property_id' => fn (array $attributes): int => Project::query()->whereKey($attributes['project_id'])->firstOrFail()->property_id,
            'original_name' => fake()->slug(2).'.pdf',
            'mime_type' => 'application/pdf',
            'size' => fake()->numberBetween(1_000, 500_000),
            'disk' => config('attachments.disk'),
            'storage_key' => 'attachments/'.Str::random(40),
        ];
    }

    /** A credential document of the contractor. */
    public function forContractor(Contractor $contractor): static
    {
        return $this->state([
            'project_id' => null,
            'contractor_id' => $contractor->id,
            'property_id' => $contractor->property_id,
        ]);
    }

    /** A request document of the quote, or an original of one of its versions. */
    public function forQuote(Quote $quote, ?QuoteVersion $version = null): static
    {
        return $this->state([
            'project_id' => null,
            'quote_id' => $quote->id,
            'quote_version_id' => $version?->id,
            'property_id' => $quote->property_id,
        ]);
    }
}
