<?php

use App\Enums\PropertyRole;
use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

describe('index', function () {
    it('lists the members with owners first and marks the current user', function () {
        $owner = User::factory()->create(['name' => 'Zoe']);
        $member = User::factory()->create(['name' => 'Adam']);
        $property = Property::factory()->ownedBy($owner)->withMember($member)->create();

        $this->actingAs($member)
            ->get(route('properties.members.index', $property))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('properties/Members')
                ->where('property.role', 'member')
                ->has('members', 2)
                ->where('members.0.id', $owner->id)
                ->where('members.0.role', 'owner')
                ->where('members.0.is_current_user', false)
                ->where('members.1.id', $member->id)
                ->where('members.1.role', 'member')
                ->where('members.1.is_current_user', true));
    });

    it('hides the property from a nonmember', function () {
        $property = Property::factory()->ownedBy(User::factory()->create())->create();

        $this->actingAs(User::factory()->create())
            ->get(route('properties.members.index', $property))
            ->assertNotFound();
    });
});

describe('store', function () {
    it('lets an owner grant an existing account access, matching the email in any case', function (string $role) {
        $owner = User::factory()->create();
        $account = User::factory()->create(['email' => 'sam@example.com']);
        $property = Property::factory()->ownedBy($owner)->create();

        $this->actingAs($owner)
            ->post(route('properties.members.store', $property), ['email' => 'Sam@Example.com', 'role' => $role])
            ->assertRedirect(route('properties.members.index', $property));

        expect($property->roleOf($account))->toBe(PropertyRole::from($role));

        $this->actingAs($account)->get(route('properties.show', $property))->assertOk();
    })->with(['member', 'owner']);

    it('refuses an email without an account and grants nothing', function () {
        $owner = User::factory()->create();
        $property = Property::factory()->ownedBy($owner)->create();

        $this->actingAs($owner)
            ->post(route('properties.members.store', $property), ['email' => 'nobody@example.com', 'role' => 'member'])
            ->assertSessionHasErrors(['email' => 'No account uses this email address. The person needs an account before you can add them.']);

        expect($property->users()->count())->toBe(1);
    });

    it('refuses to add an existing member twice', function () {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $property = Property::factory()->ownedBy($owner)->withMember($member)->create();

        $this->actingAs($owner)
            ->post(route('properties.members.store', $property), ['email' => $member->email, 'role' => 'owner'])
            ->assertSessionHasErrors(['email' => 'This person is already a member of the property.']);

        expect($property->roleOf($member))->toBe(PropertyRole::Member)
            ->and($property->users()->count())->toBe(2);
    });

    it('rejects invalid input', function (array $input, string $field) {
        $owner = User::factory()->create();
        $property = Property::factory()->ownedBy($owner)->create();

        $this->actingAs($owner)
            ->post(route('properties.members.store', $property), $input)
            ->assertSessionHasErrors($field);
    })->with([
        'missing email' => [['email' => '', 'role' => 'member'], 'email'],
        'malformed email' => [['email' => 'not-an-email', 'role' => 'member'], 'email'],
        'unknown role' => [['email' => 'sam@example.com', 'role' => 'admin'], 'role'],
    ]);

    it('forbids a member from granting access', function () {
        $member = User::factory()->create();
        $account = User::factory()->create();
        $property = Property::factory()->ownedBy(User::factory()->create())->withMember($member)->create();

        $this->actingAs($member)
            ->post(route('properties.members.store', $property), ['email' => $account->email, 'role' => 'member'])
            ->assertForbidden();

        expect($property->roleOf($account))->toBeNull();
    });

    it('hides the property from a nonmember who tries to grant access', function () {
        $outsider = User::factory()->create();
        $property = Property::factory()->ownedBy(User::factory()->create())->create();

        $this->actingAs($outsider)
            ->post(route('properties.members.store', $property), ['email' => $outsider->email, 'role' => 'owner'])
            ->assertNotFound();

        expect($property->roleOf($outsider))->toBeNull();
    });
});

describe('update', function () {
    it('lets an owner promote a member and demote another owner', function () {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $property = Property::factory()->ownedBy($owner)->withMember($member)->create();

        $this->actingAs($owner)
            ->patch(route('properties.members.update', [$property, $member]), ['role' => 'owner'])
            ->assertRedirect(route('properties.members.index', $property));
        expect($property->roleOf($member))->toBe(PropertyRole::Owner);

        $this->actingAs($owner)
            ->patch(route('properties.members.update', [$property, $owner]), ['role' => 'member'])
            ->assertSessionHasNoErrors();
        expect($property->roleOf($owner))->toBe(PropertyRole::Member);
    });

    it('changes nothing and announces nothing when the member already has the role', function () {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $property = Property::factory()->ownedBy($owner)->withMember($member)->create();

        $this->actingAs($owner)
            ->patch(route('properties.members.update', [$property, $member]), ['role' => 'member'])
            ->assertRedirect(route('properties.members.index', $property))
            ->assertInertiaFlashMissing('toast');

        expect($property->roleOf($member))->toBe(PropertyRole::Member);
    });

    it('refuses to demote the last owner', function () {
        $owner = User::factory()->create();
        $property = Property::factory()->ownedBy($owner)->withMember(User::factory()->create())->create();

        $this->actingAs($owner)
            ->patch(route('properties.members.update', [$property, $owner]), ['role' => 'member'])
            ->assertSessionHasErrors('role');

        expect($property->roleOf($owner))->toBe(PropertyRole::Owner);
    });

    it('forbids a member from changing roles', function () {
        $member = User::factory()->create();
        $property = Property::factory()->ownedBy(User::factory()->create())->withMember($member)->create();

        $this->actingAs($member)
            ->patch(route('properties.members.update', [$property, $member]), ['role' => 'owner'])
            ->assertForbidden();

        expect($property->roleOf($member))->toBe(PropertyRole::Member);
    });

    it('returns not found for a user who is not a member of the property', function () {
        $owner = User::factory()->create();
        $property = Property::factory()->ownedBy($owner)->create();
        $memberElsewhere = User::factory()->create();
        Property::factory()->ownedBy($owner)->withMember($memberElsewhere)->create();

        $this->actingAs($owner)
            ->patch(route('properties.members.update', [$property, $memberElsewhere]), ['role' => 'owner'])
            ->assertNotFound();

        expect($property->roleOf($memberElsewhere))->toBeNull();
    });
});

describe('destroy', function () {
    it('revokes access so the next request to the property is denied', function () {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $property = Property::factory()->ownedBy($owner)->withMember($member)->create();
        $member->selectProperty($property);

        $this->actingAs($owner)
            ->delete(route('properties.members.destroy', [$property, $member]))
            ->assertRedirect(route('properties.members.index', $property));

        expect($property->roleOf($member))->toBeNull();

        $this->actingAs($member)->get(route('properties.show', $property))->assertNotFound();
        $this->actingAs($member)->get(route('properties.members.index', $property))->assertNotFound();
        $this->actingAs($member)->post(route('properties.select', $property))->assertNotFound();
        $this->actingAs($member)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('workspace.currentProperty', null));
    });

    it('lets an owner remove another owner while one remains', function () {
        $owner = User::factory()->create();
        $coOwner = User::factory()->create();
        $property = Property::factory()->ownedBy($owner)->ownedBy($coOwner)->create();

        $this->actingAs($owner)
            ->delete(route('properties.members.destroy', [$property, $coOwner]))
            ->assertSessionHasNoErrors();

        expect($property->roleOf($coOwner))->toBeNull();
    });

    it('lets an owner leave while another owner remains', function () {
        $owner = User::factory()->create();
        $property = Property::factory()->ownedBy($owner)->ownedBy(User::factory()->create())->create();

        $this->actingAs($owner)
            ->delete(route('properties.members.destroy', [$property, $owner]))
            ->assertRedirect(route('properties.index'));

        expect($property->roleOf($owner))->toBeNull();
    });

    it('refuses to remove the last owner, even of an archived property', function () {
        $owner = User::factory()->create();
        $property = Property::factory()->ownedBy($owner)->withMember(User::factory()->create())->archived()->create();

        $this->actingAs($owner)
            ->delete(route('properties.members.destroy', [$property, $owner]))
            ->assertSessionHasErrors('member');

        expect($property->roleOf($owner))->toBe(PropertyRole::Owner);
    });

    it('forbids a member from revoking access', function () {
        $member = User::factory()->create();
        $otherMember = User::factory()->create();
        $property = Property::factory()->ownedBy(User::factory()->create())->withMember($member)->withMember($otherMember)->create();

        $this->actingAs($member)
            ->delete(route('properties.members.destroy', [$property, $otherMember]))
            ->assertForbidden();

        expect($property->roleOf($otherMember))->toBe(PropertyRole::Member);
    });

    it('hides the property from a nonmember who tries to revoke access', function () {
        $owner = User::factory()->create();
        $property = Property::factory()->ownedBy($owner)->create();

        $this->actingAs(User::factory()->create())
            ->delete(route('properties.members.destroy', [$property, $owner]))
            ->assertNotFound();

        expect($property->roleOf($owner))->toBe(PropertyRole::Owner);
    });
});
