<?php

namespace Database\Factories;

use App\Models\Attachment;
use App\Models\Project;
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
}
