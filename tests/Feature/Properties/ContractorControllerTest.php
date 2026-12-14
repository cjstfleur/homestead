<?php

use App\Models\Contractor;
use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('lets a member add a contractor with partial details and edit their homeowner records', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $other = Property::factory()->ownedBy($user)->create();
    $user->selectProperty($other);

    $response = $this->actingAs($user)->post(route('properties.contractors.store', $property), [
        'business_name' => ' Cedar Electric ',
        'phone' => '555-0100 ext. 2',
        'property_id' => $other->id,
        'archived_at' => now()->toDateTimeString(),
    ]);

    $contractor = $property->contractors()->sole();
    $profile = route('properties.contractors.show', [$property, $contractor]);
    $response->assertRedirect($profile);
    expect($other->contractors()->doesntExist())->toBeTrue();

    $this->get($profile)->assertInertia(fn (Assert $page) => $page
        ->component('contractors/Show')
        ->where('contractor.business_name', 'Cedar Electric')
        ->where('contractor.phone', '555-0100 ext. 2')
        ->where('contractor.email', null)
        ->where('contractor.archived_at', null));

    $fields = [
        'business_name' => 'Cedar Ridge Electric',
        'contact_name' => 'Alex Rivera',
        'phone' => '',
        'email' => 'alex@example.com',
        'website' => 'https://example.com',
        'trade' => 'Electrical',
        'notes' => 'Call in the afternoon.',
        'rating' => '4',
        'license_details' => 'License A123',
        'license_verified_on' => '2026-11-27',
        'insurance_details' => 'Liability policy B456',
        'insurance_verified_on' => '2026-12-03',
    ];

    $this->patch(route('properties.contractors.update', [$property, $contractor]), $fields)
        ->assertRedirect($profile);

    $this->get(route('properties.contractors.edit', [$property, $contractor]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('contractors/Form')
            ->where('contractor.business_name', $fields['business_name'])
            ->where('contractor.phone', null)
            ->where('contractor.contact_name', $fields['contact_name'])
            ->where('contractor.email', $fields['email'])
            ->where('contractor.website', $fields['website'])
            ->where('contractor.trade', $fields['trade'])
            ->where('contractor.notes', $fields['notes'])
            ->where('contractor.rating', 4)
            ->where('contractor.license_details', $fields['license_details'])
            ->where('contractor.license_verified_on', $fields['license_verified_on'])
            ->where('contractor.insurance_details', $fields['insurance_details'])
            ->where('contractor.insurance_verified_on', $fields['insurance_verified_on']));
});

it('retains archived profiles and excludes them from active results and new associations', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $contractor = Contractor::factory()->for($property)->create([
        'business_name' => 'Old Electric',
        'license_verified_on' => '2026-01-03',
    ]);
    $active = Contractor::factory()->for($property)->create();
    $profile = route('properties.contractors.show', [$property, $contractor]);
    $archive = route('properties.contractors.archive', [$property, $contractor]);

    $this->actingAs($user)->post($archive)->assertRedirect($profile);
    $archiveTime = $contractor->refresh()->archived_at;
    expect($archiveTime)->not->toBeNull();
    expect($property->contractors()->active()->pluck('id')->all())->toBe([$active->id]);

    $this->travel(1)->hour();
    $this->post($archive)->assertRedirect($profile);
    expect($contractor->refresh()->archived_at->equalTo($archiveTime))->toBeTrue();

    $this->get($profile)->assertInertia(fn (Assert $page) => $page
        ->where('contractor.business_name', 'Old Electric')
        ->where('contractor.license_verified_on', '2026-01-03'));
    $this->get(route('properties.contractors.index', $property))
        ->assertInertia(fn (Assert $page) => $page
            ->has('contractors.data', 1)
            ->where('contractors.data.0.id', $active->id));
    $this->get(route('properties.contractors.index', ['property' => $property, 'status' => 'archived']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('contractors.data', 1)
            ->where('contractors.data.0.id', $contractor->id));
    $this->get(route('properties.contractors.index', ['property' => $property, 'status' => 'all']))
        ->assertInertia(fn (Assert $page) => $page->has('contractors.data', 2));
});

it('returns a stale editor to the archived profile with an explanation', function (string $businessName) {
    $member = User::factory()->create();
    $owner = User::factory()->create();
    $property = Property::factory()->ownedBy($owner)->withMember($member)->create();
    $contractor = Contractor::factory()->for($property)->create(['business_name' => 'Old Electric']);
    $edit = route('properties.contractors.edit', [$property, $contractor]);

    $this->actingAs($member)->get($edit)->assertOk();
    $this->actingAs($owner)->post(route('properties.contractors.archive', [$property, $contractor]))
        ->assertRedirect(route('properties.contractors.show', [$property, $contractor]));

    $this->actingAs($member)->from($edit)->followingRedirects()
        ->patch(route('properties.contractors.update', [$property, $contractor]), [
            'business_name' => $businessName,
        ])
        ->assertInertia(fn (Assert $page) => $page
            ->component('contractors/Show')
            ->where('contractor.business_name', 'Old Electric')
            ->hasFlash('toast', ['type' => 'error', 'message' => 'This contractor has been archived. The profile is read-only.']));

    expect($contractor->refresh()->archived_at)->not->toBeNull()
        ->and($contractor->business_name)->toBe('Old Electric');
})->with([
    'valid change' => 'Changed',
    'invalid change' => '',
]);

it('rejects invalid contractor fields on create and edit', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $contractor = Contractor::factory()->for($property)->create(['business_name' => 'Cedar Electric']);
    $invalid = [
        'business_name' => '   ',
        'phone' => str_repeat('1', 51),
        'email' => 'bad-email',
        'website' => 'javascript:alert(1)',
        'rating' => 6,
        'license_verified_on' => '2026-02-30',
        'insurance_verified_on' => '12/03/2026',
    ];

    $this->actingAs($user)->post(route('properties.contractors.store', $property), $invalid)
        ->assertSessionHasErrors(array_keys($invalid));
    $this->patch(route('properties.contractors.update', [$property, $contractor]), $invalid)
        ->assertSessionHasErrors(array_keys($invalid));

    expect($property->contractors()->sole()->business_name)->toBe('Cedar Electric');
});

it('rejects year zero for both verification fields on create and edit', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $contractor = Contractor::factory()->for($property)->create(['business_name' => 'Cedar Electric']);
    $invalid = [
        'business_name' => 'Cedar Electric',
        'license_verified_on' => '0000-01-01',
        'insurance_verified_on' => '0000-01-01',
    ];

    $this->actingAs($user)->post(route('properties.contractors.store', $property), $invalid)
        ->assertSessionHasErrors(['license_verified_on', 'insurance_verified_on']);
    $this->patch(route('properties.contractors.update', [$property, $contractor]), $invalid)
        ->assertSessionHasErrors(['license_verified_on', 'insurance_verified_on']);

    expect($property->contractors()->sole()->license_verified_on)->toBeNull()
        ->and($contractor->refresh()->insurance_verified_on)->toBeNull();
});

it('denies all contractor routes after membership is revoked', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $contractor = Contractor::factory()->for($property)->create(['business_name' => 'Cedar Electric']);
    $profile = route('properties.contractors.show', [$property, $contractor]);

    $this->actingAs($user)->get($profile)->assertOk();
    $property->users()->detach($user);

    $this->get(route('properties.contractors.index', $property))->assertNotFound();
    $this->get(route('properties.contractors.create', $property))->assertNotFound();
    $this->get($profile)->assertNotFound();
    $this->get(route('properties.contractors.edit', [$property, $contractor]))->assertNotFound();
    $this->post(route('properties.contractors.store', $property), ['business_name' => 'Extra'])->assertNotFound();
    $this->patch(route('properties.contractors.update', [$property, $contractor]), ['business_name' => 'Changed'])->assertNotFound();
    $this->post(route('properties.contractors.archive', [$property, $contractor]))->assertNotFound();

    expect($property->contractors()->sole()->business_name)->toBe('Cedar Electric')
        ->and($contractor->refresh()->archived_at)->toBeNull();
});

it('rejects foreign contractor IDs even when the user belongs to both properties', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $other = Property::factory()->withMember($user)->create();
    $contractor = Contractor::factory()->for($other)->create(['business_name' => 'Cedar Electric']);

    $this->actingAs($user)->get(route('properties.contractors.show', [$property, $contractor]))->assertNotFound();
    $this->get(route('properties.contractors.edit', [$property, $contractor]))->assertNotFound();
    $this->patch(route('properties.contractors.update', [$property, $contractor]), ['business_name' => 'Changed'])->assertNotFound();
    $this->post(route('properties.contractors.archive', [$property, $contractor]))->assertNotFound();

    expect($contractor->refresh()->business_name)->toBe('Cedar Electric')
        ->and($contractor->archived_at)->toBeNull();
});

it('searches for literal text across businesses, contacts and trades without leaking foreign records', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $other = Property::factory()->withMember($user)->create();

    for ($number = 1; $number <= 14; $number++) {
        Contractor::factory()->for($property)->create(['business_name' => sprintf('Électricité_%02d', $number)]);
    }

    Contractor::factory()->for($property)->create(['business_name' => 'Alpha', 'contact_name' => 'Électricité_']);
    Contractor::factory()->for($property)->create(['business_name' => 'Zulu', 'trade' => 'Électricité_']);
    Contractor::factory()->for($property)->create(['business_name' => 'Électricité A']);
    Contractor::factory()->for($other)->create(['contact_name' => 'Électricité_']);

    $query = ['property' => $property, 'search' => 'électricité_', 'status' => 'active', 'sort' => 'desc'];
    $this->actingAs($user)->get(route('properties.contractors.index', $query))
        ->assertInertia(fn (Assert $page) => $page
            ->has('contractors.data', 15)
            ->where('contractors.total', 16)
            ->where('contractors.data.0.business_name', 'Électricité_14')
            ->where('contractors.data.14.business_name', 'Zulu')
            ->where('filters.search', 'électricité_'));

    $this->get(route('properties.contractors.index', [...$query, 'page' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('contractors.data', 1)
            ->where('contractors.data.0.business_name', 'Alpha'));

    $this->get(route('properties.contractors.index', [...$query, 'page' => 3]))
        ->assertRedirect(route('properties.contractors.index', [...$query, 'page' => 2]));
});

it('sorts accented contractor names independently of case without a search term', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    Contractor::factory()->for($property)->create(['business_name' => 'Éz Electric']);
    Contractor::factory()->for($property)->create(['business_name' => 'éa Electric']);

    $this->actingAs($user)->get(route('properties.contractors.index', $property))
        ->assertInertia(fn (Assert $page) => $page
            ->where('contractors.data.0.business_name', 'éa Electric')
            ->where('contractors.data.1.business_name', 'Éz Electric'));

    $this->get(route('properties.contractors.index', ['property' => $property, 'sort' => 'desc']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('contractors.data.0.business_name', 'Éz Electric')
            ->where('contractors.data.1.business_name', 'éa Electric'));
});
