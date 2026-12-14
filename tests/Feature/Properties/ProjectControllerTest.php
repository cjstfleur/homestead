<?php

use App\Enums\Currency;
use App\Enums\ProjectPriority;
use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\Property;
use App\Models\Room;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('keeps a DIY bathroom project and its archived room through edits, completion and archive', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create(['currency' => Currency::Cad]);
    $room = Room::factory()->for($property)->create(['name' => 'Bathroom']);

    $response = $this->actingAs($user)->post(route('properties.projects.store', $property), [
        'title' => 'Bathroom remodel',
        'room_id' => $room->id,
        'scope' => 'Replace vanity',
        'priority' => 'high',
        'budget' => '1500.05',
        'target_start_date' => '2028-02-29',
        'target_end_date' => '2028-03-01',
        'notes' => 'Reuse the mirror.',
        'status' => 'completed',
    ]);

    $project = $property->projects()->sole();
    $detail = route('properties.projects.show', [$property, $project]);
    $response->assertRedirect($detail);
    expect($project->budget_minor)->toBe(150005)
        ->and($project->currency)->toBe(Currency::Cad)
        ->and($project->status)->toBe(ProjectStatus::Planning)
        ->and($project->target_start_date)->toBe('2028-02-29');

    $this->post(route('properties.rooms.archive', [$property, $room]))->assertRedirect();
    $this->get(route('properties.projects.edit', [$property, $project]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('rooms.0.name', 'Bathroom')
            ->where('rooms.0.archived', true));
    $this->patch(route('properties.projects.update', [$property, $project]), [
        'title' => 'Bathroom refresh', 'room_id' => $room->id, 'priority' => 'low',
        'scope' => 'Replace vanity and faucet', 'notes' => 'Reuse the mirror.',
        'currency' => 'CAD', 'budget' => '1500.05',
    ])->assertRedirect($detail);
    foreach (ProjectStatus::cases() as $status) {
        $this->patch(route('properties.projects.status', [$property, $project]), ['status' => $status->value])
            ->assertRedirect($detail);
        expect($project->refresh()->status)->toBe($status);
    }
    $this->patch(route('properties.projects.status', [$property, $project]), ['status' => 'completed'])
        ->assertRedirect($detail);

    $this->post(route('properties.projects.archive', [$property, $project]))->assertRedirect($detail);
    $archivedAt = $project->refresh()->archived_at;
    $this->travel(1)->hour();
    $this->post(route('properties.projects.archive', [$property, $project]))->assertRedirect($detail);

    expect($project->refresh()->archived_at?->equalTo($archivedAt))->toBeTrue()
        ->and($project->priority)->toBe(ProjectPriority::Low);
    $this->get($detail)->assertInertia(fn (Assert $page) => $page
        ->component('projects/Show')
        ->where('project.title', 'Bathroom refresh')
        ->where('project.status', 'completed')
        ->where('project.room.name', 'Bathroom')
        ->where('project.room.archived', true)
        ->where('project.budget', '1500.05')
        ->where('project.target_start_date', null)
        ->where('project.scope', 'Replace vanity and faucet')
        ->where('project.notes', 'Reuse the mirror.'));
    $this->get(route('properties.projects.index', $property))
        ->assertInertia(fn (Assert $page) => $page->has('projects.data', 0));
    $this->get(route('properties.projects.index', ['property' => $property, 'archive' => 'archived']))
        ->assertInertia(fn (Assert $page) => $page->where('projects.data.0.id', $project->id));

    $this->get(route('properties.projects.edit', [$property, $project]))->assertNotFound();
    $this->patch(route('properties.projects.update', [$property, $project]), [
        'title' => 'Changed', 'priority' => 'high',
    ])->assertSessionHasErrors('title');
    $this->patch(route('properties.projects.status', [$property, $project]), ['status' => 'planning'])
        ->assertSessionHasErrors('status');
    expect($project->refresh()->status)->toBe(ProjectStatus::Completed)
        ->and($project->title)->toBe('Bathroom refresh');
});

it('creates a whole-property project with optional fields left blank', function () {
    $user = User::factory()->create();
    $property = Property::factory()->ownedBy($user)->create();
    $other = Property::factory()->ownedBy($user)->create();

    $this->actingAs($user)->post(route('properties.projects.store', $property), [
        'title' => 'Paint exterior', 'priority' => 'medium', 'property_id' => $other->id,
        'archived_at' => now()->toDateTimeString(),
    ])->assertRedirect();

    $project = $property->projects()->sole();
    expect($project->only('room_id', 'scope', 'notes', 'budget_minor', 'target_start_date', 'target_end_date', 'archived_at'))
        ->each->toBeNull();
    expect($other->projects()->exists())->toBeFalse();
});

it('excludes foreign and archived room choices and rejects them in project writes', function () {
    $user = User::factory()->create();
    $property = Property::factory()->ownedBy($user)->create();
    $other = Property::factory()->withMember($user)->create();
    $active = Room::factory()->for($property)->create();
    $archived = Room::factory()->for($property)->create(['archived_at' => now()]);
    $foreign = Room::factory()->for($other)->create();
    $project = Project::factory()->for($property)->create();

    $this->actingAs($user)->get(route('properties.projects.create', $property))
        ->assertInertia(fn (Assert $page) => $page->has('rooms', 1)->where('rooms.0.id', $active->id));
    foreach ([$archived, $foreign] as $room) {
        $form = ['title' => 'Test project', 'room_id' => $room->id, 'priority' => 'medium'];
        $this->post(route('properties.projects.store', $property), $form)->assertSessionHasErrors('room_id');
        $this->patch(route('properties.projects.update', [$property, $project]), $form)->assertSessionHasErrors('room_id');
    }

    expect($property->projects()->count())->toBe(1)
        ->and($project->refresh()->room_id)->toBeNull();
});

it('denies project reads and mutations after membership is removed', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $project = Project::factory()->for($property)->create();

    $this->get(route('properties.projects.index', $property))->assertRedirect(route('login'));
    $this->actingAs($user)->get(route('properties.projects.show', [$property, $project]))->assertOk();
    $property->users()->detach($user);

    $this->get(route('properties.projects.index', $property))->assertNotFound();
    $this->get(route('properties.projects.create', $property))->assertNotFound();
    $this->post(route('properties.projects.store', $property))->assertNotFound();
    $this->get(route('properties.projects.show', [$property, $project]))->assertNotFound();
    $this->get(route('properties.projects.edit', [$property, $project]))->assertNotFound();
    $this->patch(route('properties.projects.update', [$property, $project]))->assertNotFound();
    $this->patch(route('properties.projects.status', [$property, $project]))->assertNotFound();
    $this->post(route('properties.projects.archive', [$property, $project]))->assertNotFound();
});

it('scopes direct project IDs even when the user is a member of both properties', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $other = Property::factory()->withMember($user)->create();
    $foreign = Project::factory()->for($other)->create();

    $this->actingAs($user)->get(route('properties.projects.show', [$property, $foreign]))->assertNotFound();
    $this->get(route('properties.projects.edit', [$property, $foreign]))->assertNotFound();
    $this->patch(route('properties.projects.update', [$property, $foreign]))->assertNotFound();
    $this->patch(route('properties.projects.status', [$property, $foreign]))->assertNotFound();
    $this->post(route('properties.projects.archive', [$property, $foreign]))->assertNotFound();
});

it('filters, sorts and paginates literal search results within the route property', function () {
    $user = User::factory()->create();
    $property = Property::factory()->withMember($user)->create();
    $other = Property::factory()->ownedBy($user)->create();
    $user->selectProperty($other);

    for ($number = 1; $number <= 16; $number++) {
        Project::factory()->for($property)->create([
            'title' => sprintf('Étage_%02d', $number), 'status' => ProjectStatus::Scheduled,
        ]);
    }
    Project::factory()->for($property)->create(['title' => 'Étage 20', 'status' => ProjectStatus::Scheduled]);
    Project::factory()->for($property)->create(['title' => 'Étage_21']);
    Project::factory()->for($other)->create(['title' => 'Étage_99', 'status' => ProjectStatus::Scheduled]);
    $query = ['property' => $property, 'search' => 'étage_', 'status' => 'scheduled', 'sort' => 'desc'];

    $this->actingAs($user)->get(route('properties.projects.index', $query))
        ->assertInertia(fn (Assert $page) => $page
            ->has('projects.data', 15)
            ->where('projects.data.0.title', 'Étage_16')
            ->where('projects.total', 16));
    $this->get(route('properties.projects.index', [...$query, 'page' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('projects.data', 1)
            ->where('projects.data.0.title', 'Étage_01'));
});

it('rejects invalid project data before writing', function (array $input, string $field) {
    $user = User::factory()->create();
    $property = Property::factory()->ownedBy($user)->create();

    $this->actingAs($user)->post(route('properties.projects.store', $property), [
        ...['title' => 'Paint exterior', 'priority' => 'medium', 'currency' => 'USD'],
        ...$input,
    ])->assertSessionHasErrors($field);

    expect($property->projects()->exists())->toBeFalse();
})->with([
    'blank title' => [['title' => ' '], 'title'],
    'unknown priority' => [['priority' => 'urgent'], 'priority'],
    'impossible day' => [['target_start_date' => '2027-02-29'], 'target_start_date'],
    'null byte in start' => [['target_start_date' => "2027-01-\x0001", 'target_end_date' => '2027-02-01'], 'target_start_date'],
    'null byte in end' => [['target_end_date' => "2027-02-\x0001"], 'target_end_date'],
    'date and time' => [['target_end_date' => '2028-03-01T01:00:00Z'], 'target_end_date'],
    'before start' => [['target_start_date' => '2028-03-02', 'target_end_date' => '2028-03-01'], 'target_end_date'],
    'unknown currency' => [['currency' => 'XYZ'], 'currency'],
    'negative budget' => [['budget' => '-1.00'], 'budget'],
    'overflow' => [['budget' => '1000000000000'], 'budget'],
    'exponent' => [['budget' => '1e3'], 'budget'],
    'excess decimals' => [['budget' => '12.345'], 'budget'],
    'fractional yen' => [['currency' => 'JPY', 'budget' => '1.01'], 'budget'],
]);

it('stores three decimal currency budgets, zero, and calendar dates without conversion', function (Currency $currency, string $input, int $minor, string $display) {
    $user = User::factory()->create();
    $property = Property::factory()->ownedBy($user)->create(['timezone' => 'Pacific/Auckland']);

    $this->actingAs($user)->post(route('properties.projects.store', $property), [
        'title' => 'Paint exterior', 'priority' => 'medium', 'currency' => $currency->value,
        'budget' => $input, 'target_end_date' => '2028-12-31',
    ])->assertRedirect();
    $project = $property->projects()->sole();

    expect($project->budget_minor)->toBe($minor);
    $this->get(route('properties.projects.show', [$property, $project]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('project.budget', $display)
            ->where('project.currency', $currency->value)
            ->where('project.target_end_date', '2028-12-31'));
})->with([
    'three decimals' => [Currency::Kwd, '24.015', 24015, '24.015'],
    'zero budget' => [Currency::Usd, '0', 0, '0.00'],
    'zero decimals' => [Currency::Jpy, '1200', 1200, '1200'],
]);

it('rejects unknown statuses without overwriting the current status', function () {
    $user = User::factory()->create();
    $property = Property::factory()->ownedBy($user)->create();
    $project = Project::factory()->for($property)->create();

    $this->actingAs($user)->patch(route('properties.projects.status', [$property, $project]), ['status' => 'finished'])
        ->assertSessionHasErrors('status');

    expect($project->refresh()->status)->toBe(ProjectStatus::Planning);
});

it('redirects an out-of-range page to the last matching page with its filters', function () {
    $user = User::factory()->create();
    $property = Property::factory()->ownedBy($user)->create();
    Project::factory()->for($property)->create(['title' => 'Paint exterior', 'status' => ProjectStatus::Scheduled]);
    $filters = ['property' => $property, 'search' => 'paint', 'status' => 'scheduled', 'archive' => 'active', 'sort' => 'desc'];

    $this->actingAs($user)->get(route('properties.projects.index', [...$filters, 'page' => 8]))
        ->assertRedirect(route('properties.projects.index', [...$filters, 'page' => 1]));
});

it('rejects cross-property room associations at the database boundary', function () {
    $property = Property::factory()->create();
    $room = Room::factory()->create();

    expect(fn () => DB::transaction(fn () => Project::factory()->for($property)->create(['room_id' => $room->id])))
        ->toThrow(QueryException::class);

    expect($property->projects()->exists())->toBeFalse();
});
