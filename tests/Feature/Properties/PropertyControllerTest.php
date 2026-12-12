<?php

use App\Enums\Currency;
use App\Enums\PropertyRole;
use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * @return array{name: string, address: string|null, timezone: string, currency: string}
 */
function validPropertyInput(array $overrides = []): array
{
    return [
        'name' => 'Lake house',
        'address' => '12 Shore Road',
        'timezone' => 'America/Chicago',
        'currency' => 'CAD',
        ...$overrides,
    ];
}

describe('index', function () {
    it('redirects guests to the login page', function () {
        $this->get(route('properties.index'))->assertRedirect(route('login'));
    });

    it('lists only the properties the user is a member of, with the user role', function () {
        $user = User::factory()->create();
        $owned = Property::factory()->ownedBy($user)->create(['name' => 'Beach house']);
        $shared = Property::factory()->withMember($user)->create(['name' => 'Cabin']);
        Property::factory()->ownedBy(User::factory()->create())->create();

        $this->actingAs($user)
            ->get(route('properties.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('properties/Index')
                ->has('properties', 2)
                ->where('properties.0.id', $owned->id)
                ->where('properties.0.role', 'owner')
                ->where('properties.1.id', $shared->id)
                ->where('properties.1.role', 'member'));
    });

    it('lists archived properties after active ones', function () {
        $user = User::factory()->create();
        $archived = Property::factory()->ownedBy($user)->archived()->create(['name' => 'Apartment']);
        $active = Property::factory()->ownedBy($user)->create(['name' => 'Bungalow']);

        $this->actingAs($user)
            ->get(route('properties.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('properties.0.id', $active->id)
                ->where('properties.1.id', $archived->id));
    });
});

describe('store', function () {
    it('creates the property with the creator as its owner', function () {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('properties.store'), validPropertyInput());

        $property = Property::sole();
        $response->assertRedirect(route('properties.show', $property));
        expect($property)
            ->name->toBe('Lake house')
            ->address->toBe('12 Shore Road')
            ->timezone->toBe('America/Chicago')
            ->currency->toBe(Currency::Cad)
            ->archived_at->toBeNull()
            ->and($property->roleOf($user))->toBe(PropertyRole::Owner);
    });

    it('lets one user own several properties', function () {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('properties.store'), validPropertyInput(['name' => 'First']));
        $this->actingAs($user)->post(route('properties.store'), validPropertyInput(['name' => 'Second', 'address' => null]));

        expect($user->properties()->orderBy('name')->pluck('name')->all())->toBe(['First', 'Second']);
    });

    it('rejects an incomplete property and stores nothing', function () {
        $this->actingAs(User::factory()->create())
            ->post(route('properties.store'), [])
            ->assertSessionHasErrors(['name', 'timezone', 'currency']);

        $this->assertDatabaseEmpty('properties');
        $this->assertDatabaseEmpty('property_user');
    });

    it('rejects an invalid value and stores nothing', function (array $input, string $field, string $message) {
        $this->actingAs(User::factory()->create())
            ->post(route('properties.store'), validPropertyInput($input))
            ->assertSessionHasErrors([$field => $message]);

        $this->assertDatabaseEmpty('properties');
        $this->assertDatabaseEmpty('property_user');
    })->with([
        'unknown timezone' => [['timezone' => 'Mars/Olympus'], 'timezone', 'The timezone field must be a valid timezone.'],
        'unsupported currency' => [['currency' => 'XYZ'], 'currency', 'The selected currency is invalid.'],
        'lowercase currency' => [['currency' => 'usd'], 'currency', 'The selected currency is invalid.'],
        'ISO code without a minor unit' => [['currency' => 'XAU'], 'currency', 'The selected currency is invalid.'],
    ]);

    it('makes the new property the current property of the creator', function () {
        $user = User::factory()->create();
        $existing = Property::factory()->ownedBy($user)->create();
        $user->forceFill(['current_property_id' => $existing->id])->save();

        $this->actingAs($user)->post(route('properties.store'), validPropertyInput());

        expect($user->refresh()->current_property_id)->toBe(Property::where('name', 'Lake house')->value('id'));
    });

    it('leaves no orphaned property when the owner membership cannot be saved', function () {
        Event::listen('eloquent.created: '.Property::class, fn () => throw new RuntimeException('Membership failed.'));

        $this->withoutExceptionHandling();

        expect(fn () => $this->actingAs(User::factory()->create())
            ->post(route('properties.store'), validPropertyInput()))
            ->toThrow(RuntimeException::class, 'Membership failed.');

        $this->assertDatabaseEmpty('properties');
        $this->assertDatabaseEmpty('property_user');
    });
});

describe('show', function () {
    it('shows the property to a member with the member role', function () {
        $member = User::factory()->create();
        $property = Property::factory()->withMember($member)->create();

        $this->actingAs($member)
            ->get(route('properties.show', $property))
            ->assertInertia(fn (Assert $page) => $page
                ->component('properties/Show')
                ->where('property.id', $property->id)
                ->where('property.role', 'member'));
    });

    it('returns 404 to a nonmember', function () {
        $property = Property::factory()->ownedBy(User::factory()->create())->create();

        $this->actingAs(User::factory()->create())
            ->get(route('properties.show', $property))
            ->assertNotFound();
    });
});

describe('update', function () {
    it('updates the settings of one property and leaves the other unchanged', function () {
        $owner = User::factory()->create();
        $property = Property::factory()->ownedBy($owner)->create();
        $other = Property::factory()->ownedBy($owner)->create(['name' => 'Other']);

        $this->actingAs($owner)
            ->patch(route('properties.update', $property), validPropertyInput(['name' => 'Renamed', 'currency' => 'EUR']))
            ->assertRedirect(route('properties.show', $property));

        expect($property->fresh())
            ->name->toBe('Renamed')
            ->currency->toBe(Currency::Eur)
            ->and($other->fresh()->name)->toBe('Other');
    });

    it('forbids a member from changing the settings', function () {
        $member = User::factory()->create();
        $property = Property::factory()->withMember($member)->create(['name' => 'Original']);

        $this->actingAs($member)
            ->patch(route('properties.update', $property), validPropertyInput(['name' => 'Renamed']))
            ->assertForbidden();

        expect($property->fresh()->name)->toBe('Original');
    });

    it('returns 404 to a nonmember before it validates the input', function () {
        $property = Property::factory()->ownedBy(User::factory()->create())->create();

        $this->actingAs(User::factory()->create())
            ->patch(route('properties.update', $property), [])
            ->assertNotFound();
    });
});

describe('archive', function () {
    it('archives one property, keeps it available, and leaves the other active', function () {
        $owner = User::factory()->create();
        $property = Property::factory()->ownedBy($owner)->create();
        $other = Property::factory()->ownedBy($owner)->create();

        $this->actingAs($owner)
            ->post(route('properties.archive', $property))
            ->assertRedirect(route('properties.show', $property));

        expect($property->fresh()->isArchived())->toBeTrue()
            ->and($other->fresh()->isArchived())->toBeFalse()
            ->and($property->roleOf($owner))->toBe(PropertyRole::Owner);

        $this->actingAs($owner)->get(route('properties.show', $property))->assertOk();
    });

    it('restores an archived property', function () {
        $owner = User::factory()->create();
        $property = Property::factory()->ownedBy($owner)->archived()->create();

        $this->actingAs($owner)
            ->post(route('properties.restore', $property))
            ->assertRedirect(route('properties.show', $property));

        expect($property->fresh()->isArchived())->toBeFalse();
    });

    it('forbids a member from archiving the property', function () {
        $member = User::factory()->create();
        $property = Property::factory()->withMember($member)->create();

        $this->actingAs($member)
            ->post(route('properties.archive', $property))
            ->assertForbidden();

        expect($property->fresh()->isArchived())->toBeFalse();
    });
});
