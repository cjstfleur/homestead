<?php

namespace App\Actions;

use App\Concerns\SearchesLiteralText;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Property;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * @phpstan-type Option array{value: string, label: string}
 */
class ListTasks
{
    use SearchesLiteralText;

    /** @return array{tasks: LengthAwarePaginator<int, covariant array<string, mixed>>, filters: array<string, string>, projects: list<Option>, rooms: list<Option>, statuses: list<Option>, priorities: list<Option>} */
    public function __invoke(Request $request, Property $property, ?Project $project = null): array
    {
        $today = now($property->timezone)->toDateString();
        $statuses = $this->options(TaskStatus::cases());
        $priorities = $this->options(TaskPriority::cases());
        $projects = $project === null ? $this->projects($property) : [];
        $rooms = $this->rooms($property);
        $filters = [
            'search' => $this->searchText($request),
            'status' => $this->filter($request, 'status', array_column($statuses, 'value')),
            'project' => $this->filter($request, 'project', ['none', ...array_column($projects, 'value')]),
            'room' => $this->filter($request, 'room', ['none', ...array_column($rooms, 'value')]),
            'priority' => $this->filter($request, 'priority', ['none', ...array_column($priorities, 'value')]),
            'due' => $this->filter($request, 'due', ['overdue', 'today', 'upcoming', 'none']),
            'sort' => $request->query('sort') === 'desc' ? 'desc' : 'asc',
        ];
        $query = $property->tasks()->with(['project:id,title,archived_at', 'room:id,name,archived_at', 'assigneeMembership.user:id,name']);

        if ($project !== null) {
            $query->where('project_id', $project->id);
        } else {
            match ($filters['project']) {
                'all' => null,
                'none' => $query->whereNull('project_id'),
                default => $query->where('project_id', (int) $filters['project']),
            };
        }

        match ($filters['room']) {
            'all' => null,
            'none' => $query->whereNull('room_id'),
            default => $query->where('room_id', (int) $filters['room']),
        };

        match ($filters['priority']) {
            'all' => null,
            'none' => $query->whereNull('priority'),
            default => $query->where('priority', $filters['priority']),
        };

        if ($filters['status'] !== 'all') {
            $query->where('status', $filters['status']);
        }

        match ($filters['due']) {
            'overdue' => $query->where('due_date', '<', $today)->whereIn('status', TaskStatus::openValues()),
            'today' => $query->where('due_date', $today),
            'upcoming' => $query->where('due_date', '>', $today),
            'none' => $query->whereNull('due_date'),
            default => null,
        };

        $this->filterLiteralText($query->getQuery(), 'title', $filters['search']);

        $sort = $filters['sort'];
        $page = $query->orderByRaw("lower(title) $sort")->orderBy('id')->paginate(15, [
            'id', 'project_id', 'room_id', 'assignee_membership_id', 'title', 'status', 'priority', 'due_date',
        ])
            ->appends($project === null ? $filters : ['tab' => 'tasks', ...$filters]);

        return [
            'tasks' => $page->through(fn (Task $task): array => [
                'id' => $task->id,
                'title' => $task->title,
                'status' => $task->status->value,
                'status_label' => $task->status->label(),
                'priority_label' => $task->priority?->label(),
                'due_date' => $task->due_date,
                'overdue' => $task->isOverdue($today),
                'project' => $task->project?->title,
                'project_archived' => $task->project?->archived_at !== null,
                'room' => $task->room?->name,
                'room_archived' => $task->room?->archived_at !== null,
                'assignee' => $task->assigneeMembership?->user?->name,
            ]),
            'filters' => $filters,
            'projects' => $projects,
            'rooms' => $rooms,
            'statuses' => $statuses,
            'priorities' => $priorities,
        ];
    }

    /** @return list<Option> */
    public function projects(Property $property, bool $includeArchived = true, ?int $assignedId = null): array
    {
        $query = $property->projects();

        if (! $includeArchived) {
            $query->where(fn ($query) => $query->whereNull('archived_at')->orWhere('id', $assignedId));
        }

        return array_values($query->orderBy('title')->orderBy('id')->get(['id', 'title', 'archived_at'])
            ->map(fn (Project $project): array => [
                'value' => (string) $project->id,
                'label' => $project->archived_at === null ? $project->title : __(':name (archived)', ['name' => $project->title]),
            ])->all());
    }

    /** @return list<Option> */
    public function rooms(Property $property, bool $includeArchived = true, ?int $assignedId = null): array
    {
        $query = $property->rooms();

        if (! $includeArchived) {
            $query->where(fn ($query) => $query->whereNull('archived_at')->orWhere('id', $assignedId));
        }

        return array_values($query->orderBy('name')->orderBy('id')->get(['id', 'name', 'archived_at'])
            ->map(fn ($room): array => [
                'value' => (string) $room->id,
                'label' => $room->archived_at === null ? $room->name : __(':name (archived)', ['name' => $room->name]),
            ])->all());
    }

    /** @param list<TaskStatus|TaskPriority> $cases
     * @return list<Option>
     */
    public function options(array $cases): array
    {
        return array_map(fn (TaskStatus|TaskPriority $case): array => [
            'value' => $case->value,
            'label' => $case->label(),
        ], $cases);
    }

    /** @param list<string> $allowed */
    private function filter(Request $request, string $key, array $allowed): string
    {
        $value = $request->query($key);

        return is_string($value) && in_array($value, $allowed, true) ? $value : 'all';
    }
}
