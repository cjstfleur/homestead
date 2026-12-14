<?php

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Property;
use App\Models\Room;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('creates standalone and project tasks and shares completion and reopening across both lists', function () {
    $owner = User::factory()->create();
    $property = Property::factory()->ownedBy($owner)->create();
    $project = Project::factory()->for($property)->create();
    $room = Room::factory()->for($property)->create();
    $index = route('properties.tasks.index', $property);
    $projectTab = route('properties.projects.show', [$property, $project, 'tab' => 'tasks']);

    $this->actingAs($owner)->post(route('properties.tasks.store', $property), [
        'title' => 'Replace the furnace filter',
    ])->assertRedirect($index);

    $standalone = $property->tasks()->sole();
    expect($standalone->project_id)->toBeNull()
        ->and($standalone->status)->toBe(TaskStatus::Todo)
        ->and($standalone->priority)->toBeNull();

    $this->get(route('properties.tasks.create', [$property, 'from_project' => $project->id]))
        ->assertInertia(fn (Assert $page) => $page->component('tasks/Form')
            ->where('defaultProjectId', $project->id));

    $this->post(route('properties.tasks.store', [$property, 'from_project' => $project->id]), [
        'title' => 'Paint the trim',
        'description' => 'Use primer first.',
        'project_id' => $project->id,
        'room_id' => $room->id,
        'assignee_id' => $owner->id,
        'priority' => 'high',
        'due_date' => '2028-02-29',
        'status' => 'in_progress',
    ])->assertRedirect($projectTab);

    $task = $project->tasks()->sole();
    $this->get($projectTab)->assertInertia(fn (Assert $page) => $page->component('projects/Show')
        ->where('taskProgress', ['completed' => 0, 'total' => 1])
        ->has('taskList.tasks.data', 1)
        ->where('taskList.tasks.data.0.id', $task->id)
        ->where('taskList.tasks.data.0.assignee', $owner->name));
    $this->get(route('properties.tasks.edit', [$property, $task]))
        ->assertInertia(fn (Assert $page) => $page->where('task.description', 'Use primer first.')
            ->where('task.due_date', '2028-02-29')
            ->where('task.assignee_id', $owner->id));

    $this->freezeSecond();
    $completedAt = now();
    $statusUrl = route('properties.tasks.status', [$property, $task]);
    $this->from($projectTab)->patch($statusUrl, ['status' => 'completed'])->assertRedirect($projectTab);
    expect($task->refresh()->completed_at?->equalTo($completedAt))->toBeTrue();
    $this->get($projectTab)->assertInertia(fn (Assert $page) => $page
        ->where('taskProgress', ['completed' => 1, 'total' => 1])
        ->where('taskList.tasks.data.0.status', 'completed'));
    $this->get(route('properties.tasks.index', [$property, 'status' => 'completed']))
        ->assertInertia(fn (Assert $page) => $page->has('taskList.tasks.data', 1)
            ->where('taskList.tasks.data.0.id', $task->id));

    $this->travel(2)->minutes();
    $this->patch(route('properties.tasks.update', [$property, $task]), [
        'title' => 'Paint the door trim', 'project_id' => $project->id,
    ])->assertRedirect($index);
    expect($task->refresh()->status)->toBe(TaskStatus::Completed)
        ->and($task->completed_at?->equalTo($completedAt))->toBeTrue();

    $this->from($index)->patch($statusUrl, ['status' => 'todo'])->assertRedirect($index);
    expect($task->refresh()->completed_at)->toBeNull();
    $this->get($projectTab)->assertInertia(fn (Assert $page) => $page
        ->where('taskProgress', ['completed' => 0, 'total' => 1])
        ->where('taskList.tasks.data.0.status', 'todo'));
    $this->get($index)->assertInertia(fn (Assert $page) => $page
        ->where('taskList.tasks.data.0.status', 'todo'));
});

it('calculates project progress independently of filters and excludes cancelled tasks', function () {
    $owner = User::factory()->create();
    $property = Property::factory()->ownedBy($owner)->create();
    $project = Project::factory()->for($property)->create();
    Task::factory()->for($property)->for($project)->create(['status' => TaskStatus::Cancelled]);
    $overview = route('properties.projects.show', [$property, $project]);

    $this->actingAs($owner)->get($overview)
        ->assertInertia(fn (Assert $page) => $page->where('taskProgress', null));

    Task::factory()->for($property)->for($project)->create(['status' => TaskStatus::Completed]);
    Task::factory()->for($property)->for($project)->create(['status' => TaskStatus::InProgress]);

    $this->get(route('properties.projects.show', [$property, $project, 'tab' => 'tasks', 'status' => 'cancelled']))
        ->assertInertia(fn (Assert $page) => $page->where('taskProgress', ['completed' => 1, 'total' => 2])
            ->has('taskList.tasks.data', 1)
            ->where('taskList.tasks.data.0.status', 'cancelled'));
});

it('combines filters and calculates overdue using the property calendar date and open status', function () {
    $this->travelTo(Carbon::parse('2028-03-01 01:00:00', 'UTC'));
    $owner = User::factory()->create();
    $property = Property::factory()->ownedBy($owner)->create(['timezone' => 'America/Los_Angeles']);
    $project = Project::factory()->for($property)->create();
    $room = Room::factory()->for($property)->create();
    $tasks = Task::factory()->for($property)->for($project)->for($room);
    $late = $tasks->create(['title' => 'Paint the wall', 'due_date' => '2028-02-28', 'priority' => 'high']);
    $today = $tasks->create(['title' => 'Paint the door', 'due_date' => '2028-02-29', 'priority' => 'high']);
    $tasks->create(['title' => 'Paint the hall', 'due_date' => '2028-02-28', 'priority' => 'high', 'status' => 'completed']);
    $tasks->create(['title' => 'Paint the ceiling', 'due_date' => '2028-02-28', 'priority' => 'high', 'status' => 'cancelled']);
    $tasks->create(['title' => 'Paint the trim', 'due_date' => '2028-02-28', 'priority' => 'low']);
    $tasks->create(['title' => 'Hang the mirror', 'due_date' => '2028-02-28', 'priority' => 'high']);
    Task::factory()->for($property)->for($project)->create(['title' => 'Paint the other wall', 'due_date' => '2028-02-28', 'priority' => 'high']);
    Task::factory()->for($property)->for($room)->create(['title' => 'Paint the shelf', 'due_date' => '2028-02-28', 'priority' => 'high']);

    $this->actingAs($owner)->get(route('properties.tasks.index', [
        'property' => $property,
        'search' => 'PAINT',
        'project' => $project->id,
        'room' => $room->id,
        'priority' => 'high',
        'due' => 'overdue',
    ]))->assertInertia(fn (Assert $page) => $page->has('taskList.tasks.data', 1)
        ->where('taskList.tasks.data.0.id', $late->id)
        ->where('taskList.tasks.data.0.overdue', true));

    $this->get(route('properties.tasks.index', [$property, 'due' => 'today', 'status' => 'todo']))
        ->assertInertia(fn (Assert $page) => $page->has('taskList.tasks.data', 1)
            ->where('taskList.tasks.data.0.id', $today->id)
            ->where('taskList.tasks.data.0.overdue', false));
});

it('sorts, paginates and returns to a valid page with filters preserved', function () {
    $owner = User::factory()->create();
    $property = Property::factory()->ownedBy($owner)->create();
    Task::factory()->for($property)->count(16)->sequence(fn ($sequence) => [
        'title' => sprintf('Task %02d', $sequence->index + 1),
    ])->create();

    $filters = ['property' => $property, 'project' => 'none', 'sort' => 'desc'];
    $this->actingAs($owner)->get(route('properties.tasks.index', $filters))->assertInertia(fn (Assert $page) => $page
        ->has('taskList.tasks.data', 15)
        ->where('taskList.tasks.data.0.title', 'Task 16')
        ->where('taskList.tasks.last_page', 2));

    $this->get(route('properties.tasks.index', [...$filters, 'page' => 2]))->assertInertia(fn (Assert $page) => $page
        ->has('taskList.tasks.data', 1)
        ->where('taskList.tasks.data.0.title', 'Task 01'));

    $this->get(route('properties.tasks.index', [...$filters, 'page' => 3]))
        ->assertRedirectContains('project=none')
        ->assertRedirectContains('sort=desc')
        ->assertRedirectContains('page=2');
});

it('rejects foreign associations on create and edit even for an owner of both properties', function () {
    $owner = User::factory()->create();
    $outsider = User::factory()->create();
    $property = Property::factory()->ownedBy($owner)->create();
    $other = Property::factory()->ownedBy($owner)->withMember($outsider)->create();
    $project = Project::factory()->for($other)->create();
    $room = Room::factory()->for($other)->create();
    $task = Task::factory()->for($property)->create();
    $payload = [
        'title' => 'Invalid associations', 'project_id' => $project->id,
        'room_id' => $room->id, 'assignee_id' => $outsider->id, 'status' => 'todo',
    ];
    $errors = [
        'project_id' => 'Choose an active project for this property.',
        'room_id' => 'Choose an active room or area for this property.',
        'assignee_id' => 'Choose a member of this property.',
    ];

    $this->actingAs($owner)->post(route('properties.tasks.store', $property), $payload)
        ->assertSessionHasErrors($errors);
    $this->patch(route('properties.tasks.update', [$property, $task]), $payload)
        ->assertSessionHasErrors($errors);

    $this->assertDatabaseCount('tasks', 1);
    expect($task->refresh()->title)->not->toBe('Invalid associations');
});

it('scopes task routes to the property and rechecks membership after removal', function () {
    $member = User::factory()->create();
    $property = Property::factory()->withMember($member)->create();
    $other = Property::factory()->withMember($member)->create();
    $task = Task::factory()->for($property)->create();
    $status = route('properties.tasks.status', [$property, $task]);

    $this->get(route('properties.tasks.index', $property))->assertRedirect(route('login'));

    $this->actingAs($member)->get(route('properties.tasks.edit', [$other, $task]))->assertNotFound();
    $this->patch(route('properties.tasks.status', [$other, $task]), ['status' => 'completed'])->assertNotFound();
    $this->get(route('properties.tasks.edit', [$property, $task]))->assertOk();

    $property->users()->detach($member);
    $this->get(route('properties.tasks.index', $property))->assertNotFound();
    $this->patch($status, ['status' => 'completed'])->assertNotFound();
    expect($task->refresh()->status)->toBe(TaskStatus::Todo);
});

it('clears the assignee when their property membership is removed', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $property = Property::factory()->ownedBy($owner)->withMember($member)->create();

    $this->actingAs($owner)->post(route('properties.tasks.store', $property), [
        'title' => 'Check the vents', 'assignee_id' => $member->id,
    ])->assertRedirect();

    $task = $property->tasks()->sole();
    $this->delete(route('properties.members.destroy', [$property, $member]))->assertRedirect();

    $this->get(route('properties.tasks.edit', [$property, $task]))
        ->assertInertia(fn (Assert $page) => $page->where('task.assignee_id', null));
});

it('rejects malformed task fields and protects the property and completion timestamp', function () {
    $owner = User::factory()->create();
    $property = Property::factory()->ownedBy($owner)->create();
    $other = Property::factory()->ownedBy($owner)->create();
    $store = route('properties.tasks.store', $property);

    $this->actingAs($owner)->post($store, [
        'title' => '', 'status' => 'finished', 'priority' => 'urgent', 'due_date' => '2027-02-29',
    ])->assertSessionHasErrors(['title', 'status', 'priority', 'due_date']);

    $this->post($store, [
        'title' => 'Clean the gutters', 'property_id' => $other->id, 'completed_at' => '2000-01-01',
    ])->assertRedirect();
    expect($property->tasks()->sole()->completed_at)->toBeNull();
    expect($other->tasks()->exists())->toBeFalse();
});

it('preserves archived project and room references on existing tasks and rejects new assignments', function () {
    $owner = User::factory()->create();
    $property = Property::factory()->ownedBy($owner)->create();
    $project = Project::factory()->for($property)->create(['archived_at' => now()]);
    $room = Room::factory()->for($property)->create(['archived_at' => now()]);
    $task = Task::factory()->for($property)->for($project)->for($room)->create();
    $payload = [
        'title' => 'Review the finished work',
        'status' => 'completed',
        'project_id' => $project->id,
        'room_id' => $room->id,
    ];

    $this->actingAs($owner)->get(route('properties.tasks.edit', [$property, $task]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('projects.0.label', $project->title.' (archived)')
            ->where('rooms.0.label', $room->name.' (archived)'));

    $this->patch(route('properties.tasks.update', [$property, $task]), $payload)->assertRedirect();
    expect($task->refresh()->project_id)->toBe($project->id)
        ->and($task->room_id)->toBe($room->id)
        ->and($task->completed_at)->not->toBeNull();

    $this->post(route('properties.tasks.store', $property), $payload)
        ->assertSessionHasErrors(['project_id', 'room_id']);
    $this->assertDatabaseCount('tasks', 1);
});

it('returns project-context saves to a list containing the changed task', function () {
    $owner = User::factory()->create();
    $property = Property::factory()->ownedBy($owner)->create();
    $original = Project::factory()->for($property)->create();
    $destination = Project::factory()->for($property)->create();
    $task = Task::factory()->for($property)->for($original, 'project')->create();

    $this->actingAs($owner)->patch(route('properties.tasks.update', [$property, $task, 'from_project' => $original->id]), [
        'title' => 'Move the painting task', 'project_id' => $destination->id,
    ])->assertRedirect(route('properties.projects.show', [$property, $destination, 'tab' => 'tasks']));
    expect($task->refresh()->project_id)->toBe($destination->id);

    $this->post(route('properties.tasks.store', [$property, 'from_project' => $original->id]), [
        'title' => 'Clean out the shed',
    ])->assertRedirect(route('properties.tasks.index', $property));
    expect($property->tasks()->where('title', 'Clean out the shed')->sole()->project_id)->toBeNull();
});

it('rejects a foreign assignee at the database boundary', function (bool $useAssigneeProperty) {
    $owner = User::factory()->create();
    $property = Property::factory()->create();
    $other = Property::factory()->ownedBy($owner)->create();
    $task = Task::factory()->for($property)->create();
    $membership = $other->users()->sole()->membership;

    expect(fn () => $task->assignment()->create([
        'property_id' => $useAssigneeProperty ? $other->id : $property->id,
        'membership_id' => $membership->id,
    ]))->toThrow(QueryException::class);
})->with([true, false]);
