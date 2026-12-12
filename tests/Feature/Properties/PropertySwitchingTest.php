<?php

use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

describe('select', function () {
    it('redirects guests to the login page', function () {
        $property = Property::factory()->create();

        $this->post(route('properties.select', $property))->assertRedirect(route('login'));
    });

    it('remembers the chosen property and opens it', function () {
        $user = User::factory()->create();
        Property::factory()->ownedBy($user)->create(['name' => 'Apartment']);
        $cabin = Property::factory()->withMember($user)->create(['name' => 'Cabin']);

        $this->actingAs($user)
            ->post(route('properties.select', $cabin))
            ->assertRedirect(route('properties.show', $cabin));

        expect($user->refresh()->current_property_id)->toBe($cabin->id);
    });

    it('restores the chosen property after the user signs in again', function () {
        $user = User::factory()->create();
        Property::factory()->ownedBy($user)->create(['name' => 'Apartment']);
        $cabin = Property::factory()->ownedBy($user)->create(['name' => 'Cabin']);

        $this->actingAs($user)->post(route('properties.select', $cabin));
        $this->post(route('logout'));
        $this->assertGuest();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        $this->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('workspace.currentProperty.id', $cabin->id));
    });

    it('switches the creator to a new property', function () {
        $user = User::factory()->create();
        $existing = Property::factory()->ownedBy($user)->create();
        $user->forceFill(['current_property_id' => $existing->id])->save();

        $this->actingAs($user)->post(route('properties.store'), [
            'name' => 'Cabin',
            'timezone' => 'America/Chicago',
            'currency' => 'USD',
        ]);

        expect($user->refresh()->current_property_id)->toBe(Property::where('name', 'Cabin')->value('id'));
    });

    it('hides the property of another user behind a 404 and keeps the preference', function () {
        $user = User::factory()->create();
        $own = Property::factory()->ownedBy($user)->create();
        $user->forceFill(['current_property_id' => $own->id])->save();
        $other = Property::factory()->ownedBy(User::factory()->create())->create();

        $this->actingAs($user)
            ->post(route('properties.select', $other))
            ->assertNotFound();

        expect($user->refresh()->current_property_id)->toBe($own->id);
    });

    it('refuses an archived property and keeps the preference', function () {
        $user = User::factory()->create();
        $active = Property::factory()->ownedBy($user)->create();
        $user->forceFill(['current_property_id' => $active->id])->save();
        $archived = Property::factory()->ownedBy($user)->archived()->create();

        $this->actingAs($user)
            ->from(route('properties.index'))
            ->post(route('properties.select', $archived))
            ->assertRedirect(route('properties.index'))
            ->assertSessionHasErrors('property');

        expect($user->refresh()->current_property_id)->toBe($active->id);
    });
});

describe('shared workspace', function () {
    it('is not shared with guests', function () {
        $this->get(route('home'))
            ->assertInertia(fn (Assert $page) => $page->where('workspace', null));
    });

    it('lists only the active properties of the user and shows the chosen one', function () {
        $user = User::factory()->create();
        $apartment = Property::factory()->ownedBy($user)->create(['name' => 'Apartment']);
        $cabin = Property::factory()->withMember($user)->create(['name' => 'Cabin']);
        Property::factory()->ownedBy($user)->archived()->create(['name' => 'Barn']);
        Property::factory()->ownedBy(User::factory()->create())->create(['name' => 'Other home']);
        $user->forceFill(['current_property_id' => $cabin->id])->save();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('workspace.currentProperty', ['id' => $cabin->id, 'name' => 'Cabin'])
                ->where('workspace.properties', [
                    ['id' => $apartment->id, 'name' => 'Apartment'],
                    ['id' => $cabin->id, 'name' => 'Cabin'],
                ]));
    });

    it('falls back to the first active property when the preference is not usable', function (string $reason) {
        $user = User::factory()->create();
        $fallback = Property::factory()->ownedBy($user)->create(['name' => 'Apartment']);
        $stale = Property::factory()->ownedBy($user)->create(['name' => 'Bungalow']);
        $user->forceFill(['current_property_id' => $stale->id])->save();

        match ($reason) {
            'archived' => $stale->archive(),
            'membership revoked' => $stale->users()->detach($user),
            'deleted' => $stale->delete(),
        };

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('workspace.currentProperty.id', $fallback->id)
                ->has('workspace.properties', 1)
                ->where('workspace.properties.0.id', $fallback->id));
    })->with(['archived', 'membership revoked', 'deleted']);

    it('picks the first active property by name when nothing was chosen', function () {
        $user = User::factory()->create();
        Property::factory()->ownedBy($user)->create(['name' => 'Cabin']);
        $apartment = Property::factory()->ownedBy($user)->create(['name' => 'Apartment']);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('workspace.currentProperty.id', $apartment->id));
    });

    it('has no current property when no active property remains', function () {
        $user = User::factory()->create();
        $property = Property::factory()->ownedBy($user)->create();
        $user->forceFill(['current_property_id' => $property->id])->save();
        $property->archive();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('workspace.currentProperty', null)
                ->where('workspace.properties', []));
    });
});
