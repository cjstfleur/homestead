<?php

namespace Database\Factories;

use App\Enums\Currency;
use App\Enums\PropertyRole;
use App\Models\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Property>
 */
class PropertyFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->streetName().' house',
            'address' => fake()->address(),
            'timezone' => fake()->timezone(),
            'currency' => Currency::Usd,
        ];
    }

    /**
     * Indicate that the property is archived.
     */
    public function archived(): static
    {
        return $this->state(fn (array $attributes) => [
            'archived_at' => now(),
        ]);
    }

    /**
     * Attach the given user as an owner of the property.
     */
    public function ownedBy(User $user): static
    {
        return $this->hasAttached($user, ['role' => PropertyRole::Owner], 'users');
    }

    /**
     * Attach the given user as a member of the property.
     */
    public function withMember(User $user): static
    {
        return $this->hasAttached($user, ['role' => PropertyRole::Member], 'users');
    }
}
