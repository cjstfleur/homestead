<?php

use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * @return array{0: User, 1: Property}
 */
function propertyWithUser(string $relation): array
{
    $user = User::factory()->create();

    $property = match ($relation) {
        'owner' => Property::factory()->ownedBy($user)->create(),
        'member' => Property::factory()->withMember($user)->create(),
        'nonmember' => Property::factory()->ownedBy(User::factory()->create())->create(),
    };

    return [$user, $property];
}

test('property abilities follow the membership role', function (string $relation, string $ability, bool $allowed, ?int $deniedStatus) {
    [$user, $property] = propertyWithUser($relation);

    $response = Gate::forUser($user)->inspect($ability, $property);

    expect($response->allowed())->toBe($allowed)
        ->and($response->status())->toBe($deniedStatus);
})->with([
    'owner can view' => ['owner', 'view', true, null],
    'owner can update' => ['owner', 'update', true, null],
    'member can view' => ['member', 'view', true, null],
    'member cannot update' => ['member', 'update', false, null],
    'nonmember gets not found on view' => ['nonmember', 'view', false, 404],
    'nonmember gets not found on update' => ['nonmember', 'update', false, 404],
    'owner can manage members' => ['owner', 'manageMembers', true, null],
    'member cannot manage members' => ['member', 'manageMembers', false, null],
    'nonmember gets not found on manage members' => ['nonmember', 'manageMembers', false, 404],
]);
