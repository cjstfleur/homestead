<?php

namespace App\Http\Controllers;

use App\Actions\ListTasks;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Http\Requests\TaskRequest;
use App\Models\Project;
use App\Models\Property;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TaskController extends Controller
{
    public function __construct(private ListTasks $listTasks) {}

    public function index(Request $request, Property $property): Response|RedirectResponse
    {
        $list = ($this->listTasks)($request, $property);
        $page = $list['tasks'];

        if ($page->currentPage() > $page->lastPage()) {
            return redirect()->to($page->url($page->lastPage()));
        }

        return Inertia::render('tasks/Index', [
            'property' => $property->only('id', 'name'),
            'taskList' => $list,
        ]);
    }

    public function create(Request $request, Property $property): Response
    {
        $context = $this->projectContext($request, $property);

        return $this->form($property, null, $context);
    }

    public function store(TaskRequest $request, Property $property): RedirectResponse
    {
        $context = $this->projectContext($request, $property);

        $task = $this->save($request, $property);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Task created.')]);

        return $this->returnToList($property, $context, $task);
    }

    public function edit(Request $request, Property $property, Task $task): Response
    {
        return $this->form($property, $task, $this->projectContext($request, $property));
    }

    public function update(TaskRequest $request, Property $property, Task $task): RedirectResponse
    {
        $context = $this->projectContext($request, $property);

        $task = $this->save($request, $property, $task);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Task updated.')]);

        return $this->returnToList($property, $context, $task);
    }

    public function status(Request $request, Property $property, Task $task): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', 'string', Rule::enum(TaskStatus::class)]]);
        $status = TaskStatus::from($data['status']);

        DB::transaction(function () use ($property, $task, $status): void {
            $current = $property->tasks()->whereKey($task->id)->lockForUpdate()->firstOrFail();
            $current->update(['status' => $status, 'completed_at' => $current->completedAtFor($status)]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Task status updated.')]);

        return back(fallback: route('properties.tasks.index', $property));
    }

    private function form(Property $property, ?Task $task, ?Project $context): Response
    {
        $assignees = $property->users()->orderBy('name')->orderBy('users.id')->get(['users.id', 'name'])
            ->map(fn (User $user): array => ['value' => (string) $user->id, 'label' => $user->name]);

        return Inertia::render('tasks/Form', [
            'property' => $property->only('id', 'name'),
            'contextProject' => $context?->only('id', 'title'),
            'defaultProjectId' => $context?->archived_at === null ? $context?->id : null,
            'projects' => $this->listTasks->projects($property, includeArchived: false, assignedId: $task?->project_id),
            'rooms' => $this->listTasks->rooms($property, includeArchived: false, assignedId: $task?->room_id),
            'assignees' => $assignees,
            'statuses' => $this->listTasks->options(TaskStatus::cases()),
            'priorities' => $this->listTasks->options(TaskPriority::cases()),
            'task' => $task === null ? null : [
                ...$task->only('id', 'title', 'description', 'project_id', 'room_id', 'due_date'),
                'status' => $task->status->value,
                'priority' => $task->priority?->value,
                'assignee_id' => $task->assignment?->membership?->user_id,
            ],
        ]);
    }

    private function save(TaskRequest $request, Property $property, ?Task $task = null): Task
    {
        return DB::transaction(function () use ($request, $property, $task): Task {
            $current = $task === null
                ? $property->tasks()->make()
                : $property->tasks()->whereKey($task->id)->lockForUpdate()->firstOrFail();

            $this->persist($request, $property, $current);

            return $current;
        }, attempts: 3);
    }

    private function persist(TaskRequest $request, Property $property, Task $current): void
    {
        $data = $request->validated();
        $projectId = isset($data['project_id']) ? (int) $data['project_id'] : null;
        $roomId = isset($data['room_id']) ? (int) $data['room_id'] : null;
        $assigneeId = isset($data['assignee_id']) ? (int) $data['assignee_id'] : null;
        $errors = [];

        if ($projectId !== null && $projectId !== $current->project_id
            && $property->projects()->active()->whereKey($projectId)->lockForUpdate()->first(['id']) === null) {
            $errors['project_id'] = __('Choose an active project for this property.');
        }

        if (! $property->canAssignRoom($roomId, $current->room_id)) {
            $errors['room_id'] = __('Choose an active room or area for this property.');
        }

        $membership = $assigneeId === null ? null : $property->users()->whereKey($assigneeId)
            ->lockForUpdate()->first(['users.id'])?->membership;

        if ($assigneeId !== null && $membership === null) {
            $errors['assignee_id'] = __('Choose a member of this property.');
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $current->fill([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'project_id' => $projectId,
            'room_id' => $roomId,
            'priority' => $data['priority'] ?? null,
            'due_date' => $data['due_date'] ?? null,
        ]);

        if (isset($data['status'])) {
            $status = TaskStatus::from($data['status']);
            $current->fill(['status' => $status, 'completed_at' => $current->completedAtFor($status)]);
        }

        $current->save();

        if ($membership === null) {
            $current->assignment()->delete();
        } else {
            $current->assignment()->updateOrCreate([], [
                'property_id' => $property->id,
                'membership_id' => $membership->id,
            ]);
        }
    }

    private function projectContext(Request $request, Property $property): ?Project
    {
        $id = filter_var($request->query('from_project'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $id === false ? null : $property->projects()->whereKey($id)->first();
    }

    private function returnToList(Property $property, ?Project $context, Task $task): RedirectResponse
    {
        return $context === null || $task->project_id === null
            ? to_route('properties.tasks.index', $property)
            : to_route('properties.projects.show', [$property, $task->project_id, 'tab' => 'tasks']);
    }
}
