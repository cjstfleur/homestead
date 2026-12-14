<?php

use App\Models\Property;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('lets a member create and rename an exterior area within the route property', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $other = Property::factory()->ownedBy($user)->create();
    $user->selectProperty($other);

    $this->actingAs($user)->post(route('properties.rooms.store', $property), [
        'name' => ' Back patio ',
        'property_id' => $other->id,
        'archived_at' => now()->toDateTimeString(),
    ])->assertRedirect(route('properties.rooms.index', $property));

    $room = $property->rooms()->sole();
    expect($room->name)->toBe('Back patio')
        ->and($room->archived_at)->toBeNull()
        ->and($other->rooms()->exists())->toBeFalse();

    $this->patch(route('properties.rooms.update', [$property, $room]), [
        'name' => 'Rear deck',
    ])->assertRedirect(route('properties.rooms.index', $property));

    expect($room->refresh()->name)->toBe('Rear deck');
});

it('excludes archived rooms from new associations and retains their IDs and names', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $room = Room::factory()->for($property)->create(['name' => 'Sunroom']);
    $active = Room::factory()->for($property)->create(['name' => 'Kitchen']);

    $this->actingAs($user)
        ->post(route('properties.rooms.archive', [$property, $room]))
        ->assertRedirect(route('properties.rooms.index', $property));

    $historicalRoom = $property->rooms()->findOrFail($room->id);
    expect($historicalRoom->archived_at)->not->toBeNull()
        ->and($historicalRoom->name)->toBe('Sunroom')
        ->and($property->rooms()->active()->pluck('id')->all())->toBe([$active->id]);

    $this->travel(1)->hour();

    $this->post(route('properties.rooms.archive', [$property, $room]))
        ->assertRedirect(route('properties.rooms.index', $property));
    $this->patch(route('properties.rooms.update', [$property, $room]), ['name' => 'Renamed'])
        ->assertSessionHasErrors('name');

    expect($room->refresh()->archived_at->equalTo($historicalRoom->archived_at))->toBeTrue()
        ->and($room->name)->toBe('Sunroom');

    $this->get(route('properties.rooms.index', $property))
        ->assertInertia(fn (Assert $page) => $page
            ->component('properties/Rooms')
            ->has('rooms.data', 1)
            ->where('rooms.data.0.id', $active->id));

    $this->get(route('properties.rooms.index', ['property' => $property, 'status' => 'archived']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('rooms.data', 1)
            ->where('rooms.data.0.id', $room->id)
            ->where('rooms.data.0.name', 'Sunroom'));
});

it('rejects invalid room names on create and edit', function (mixed $name) {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $room = Room::factory()->for($property)->create(['name' => 'Kitchen']);

    $this->actingAs($user)
        ->post(route('properties.rooms.store', $property), ['name' => $name])
        ->assertSessionHasErrors('name');
    $this->patch(route('properties.rooms.update', [$property, $room]), ['name' => $name])
        ->assertSessionHasErrors('name');

    expect($property->rooms()->pluck('name')->all())->toBe(['Kitchen']);
})->with([
    'blank' => ['   '],
    'array' => [['Kitchen']],
    'too long' => [str_repeat('a', 256)],
]);

it('denies access to room routes when membership has been revoked', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $room = Room::factory()->for($property)->create();

    $this->actingAs($user)->get(route('properties.rooms.index', $property))->assertOk();
    $property->users()->detach($user);

    $this->get(route('properties.rooms.index', $property))->assertNotFound();
    $this->post(route('properties.rooms.store', $property), ['name' => 'Extra'])->assertNotFound();
    $this->patch(route('properties.rooms.update', [$property, $room]), ['name' => 'Extra'])->assertNotFound();
    $this->post(route('properties.rooms.archive', [$property, $room]))->assertNotFound();

    expect($property->rooms()->count())->toBe(1)
        ->and($room->fresh()->name)->toBe($room->name)
        ->and($room->fresh()->archived_at)->toBeNull();
});

it('rejects a room ID from a different property even when the user belongs to both', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $other = Property::factory()->withMember($user)->create();
    $room = Room::factory()->for($other)->create();

    $this->actingAs($user)
        ->patch(route('properties.rooms.update', [$property, $room]), ['name' => 'Wrong property'])
        ->assertNotFound();
    $this->post(route('properties.rooms.archive', [$property, $room]))->assertNotFound();

    expect($room->fresh()->name)->toBe($room->name)
        ->and($room->fresh()->archived_at)->toBeNull()
        ->and($property->rooms()->active()->exists())->toBeFalse();
});

it('paginates sorted search results within the route property', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $other = Property::factory()->withMember($user)->create();

    for ($number = 1; $number <= 16; $number++) {
        Room::factory()->for($property)->create(['name' => sprintf('Étage_%02d', $number)]);
    }

    Room::factory()->for($property)->create(['name' => 'Étage A']);
    Room::factory()->for($other)->create(['name' => 'Étage_99']);

    $query = ['property' => $property, 'search' => 'étage_', 'sort' => 'desc'];
    $this->actingAs($user)->get(route('properties.rooms.index', $query))
        ->assertInertia(fn (Assert $page) => $page
            ->has('rooms.data', 15)
            ->where('rooms.data.0.name', 'Étage_16')
            ->where('rooms.total', 16));

    $this->get(route('properties.rooms.index', [...$query, 'page' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('rooms.data', 1)
            ->where('rooms.data.0.name', 'Étage_01'));
});
