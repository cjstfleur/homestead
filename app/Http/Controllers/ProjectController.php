<?php

namespace App\Http\Controllers;

use App\Actions\ListProjectDocuments;
use App\Actions\ListQuotes;
use App\Actions\ListTasks;
use App\Concerns\SearchesLiteralText;
use App\Enums\Currency;
use App\Enums\ProjectPriority;
use App\Enums\ProjectStatus;
use App\Http\Requests\ProjectRequest;
use App\Models\Project;
use App\Models\Property;
use App\Models\Room;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * @phpstan-type ProjectRoom array{id: int, name: string, archived: bool}
 * @phpstan-type ProjectSummary array{
 *     id: int, title: string, status: string, status_label: string,
 *     priority: string, priority_label: string, budget: ?string,
 *     currency: string, archived: bool, room: ?ProjectRoom
 * }
 * @phpstan-type ProjectDetail array{
 *     id: int, title: string, status: string, status_label: string,
 *     priority: string, priority_label: string, budget: ?string,
 *     currency: string, archived: bool, room: ?ProjectRoom,
 *     scope: ?string, notes: ?string, target_start_date: ?string, target_end_date: ?string
 * }
 */
class ProjectController extends Controller
{
    use SearchesLiteralText;

    public function index(Request $request, Property $property): Response|RedirectResponse
    {
        $search = $this->searchText($request);
        $status = $request->query('status');
        $status = is_string($status) ? ProjectStatus::tryFrom($status) : null;
        $archive = match ($request->query('archive')) {
            'all' => 'all',
            'archived' => 'archived',
            default => 'active',
        };
        $sort = $request->query('sort') === 'desc' ? 'desc' : 'asc';
        $filters = ['search' => $search, 'status' => $status->value ?? 'all', 'archive' => $archive, 'sort' => $sort];
        $projects = $property->projects()->with('room:id,name,archived_at');

        match ($archive) {
            'active' => $projects->active(),
            'archived' => $projects->whereNotNull('archived_at'),
            'all' => null,
        };

        if ($status !== null) {
            $projects->where('status', $status->value);
        }

        $this->filterLiteralText($projects->getQuery(), 'title', $search);

        $page = $projects->orderByRaw("lower(title) $sort")->orderBy('id')
            ->paginate(15, ['id', 'room_id', 'title', 'status', 'priority', 'budget_minor', 'currency', 'archived_at'])
            ->appends($filters);

        if ($page->currentPage() > $page->lastPage()) {
            return redirect()->to($page->url($page->lastPage()));
        }

        return Inertia::render('projects/Index', [
            'property' => $property->only('id', 'name'),
            'projects' => $page->through($this->summary(...)),
            'filters' => $filters,
            'statuses' => $this->statuses(),
        ]);
    }

    public function create(Property $property): Response
    {
        return $this->form($property);
    }

    public function store(ProjectRequest $request, Property $property): RedirectResponse
    {
        $attributes = $request->projectAttributes();

        $project = DB::transaction(function () use ($property, $attributes): Project {
            $this->validateRoom($property, $attributes['room_id']);

            return $property->projects()->create($attributes);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Project created.')]);

        return to_route('properties.projects.show', [$property, $project]);
    }

    public function show(
        Request $request, Property $property, Project $project,
        ListTasks $listTasks, ListProjectDocuments $listDocuments, ListQuotes $listQuotes,
    ): Response|RedirectResponse {
        $tab = $request->query('tab');
        $list = $tab === 'tasks' ? $listTasks($request, $property, $project) : null;
        $documentList = $tab === 'documents' ? $listDocuments($request, $project) : null;
        $quoteList = $tab === 'quotes' ? $listQuotes($request, $property, $project) : null;
        $page = $list['tasks'] ?? $documentList['documents'] ?? $quoteList['quotes'] ?? null;

        if ($page !== null && $page->currentPage() > $page->lastPage()) {
            return redirect()->to($page->url($page->lastPage()));
        }

        return Inertia::render('projects/Show', [
            'property' => $property->only('id', 'name'),
            'project' => $this->detail($project),
            'statuses' => $this->statuses(),
            'taskProgress' => $project->taskProgress(),
            'quoteCount' => $project->quotes()->where('property_id', $property->id)->count(),
            'taskList' => $list,
            'documentList' => $documentList,
            'quoteList' => $quoteList,
        ]);
    }

    public function edit(Property $property, Project $project): Response
    {
        abort_if($project->archived_at !== null, 404);

        return $this->form($property, $project);
    }

    public function update(ProjectRequest $request, Property $property, Project $project): RedirectResponse
    {
        $attributes = $request->projectAttributes();

        DB::transaction(function () use ($property, $project, $attributes): void {
            $current = $property->projects()->whereKey($project->id)->lockForUpdate()->firstOrFail();

            if ($current->archived_at !== null) {
                throw ValidationException::withMessages(['title' => __('This project has been archived.')]);
            }

            $this->validateRoom($property, $attributes['room_id'], $current->room_id);

            $current->update($attributes);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Project updated.')]);

        return to_route('properties.projects.show', [$property, $project]);
    }

    public function status(Request $request, Property $property, Project $project): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::enum(ProjectStatus::class)]]);

        $updated = $property->projects()->active()->whereKey($project->id)->update(['status' => $data['status']]);

        if ($updated === 0 && ! $property->projects()->active()->whereKey($project->id)->exists()) {
            throw ValidationException::withMessages(['status' => __('This project has been archived.')]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Project status updated.')]);

        return to_route('properties.projects.show', [$property, $project]);
    }

    public function archive(Property $property, Project $project): RedirectResponse
    {
        $property->projects()->active()->whereKey($project->id)->update(['archived_at' => now()]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Project archived.')]);

        return to_route('properties.projects.show', [$property, $project]);
    }

    private function validateRoom(Property $property, ?int $roomId, ?int $currentRoomId = null): void
    {
        if (! $property->canAssignRoom($roomId, $currentRoomId)) {
            throw ValidationException::withMessages(['room_id' => __('Choose an active room or area for this property.')]);
        }
    }

    private function form(Property $property, ?Project $project = null): Response
    {
        $detail = $project === null ? null : $this->detail($project);
        $rooms = $property->rooms()->active()->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'archived_at'])->map($this->room(...));
        $assignedRoom = $detail['room'] ?? null;

        if ($assignedRoom !== null && $assignedRoom['archived']) {
            $rooms->prepend($assignedRoom);
        }

        return Inertia::render('projects/Form', [
            'property' => $property->only('id', 'name', 'currency'),
            'project' => $detail,
            'rooms' => $rooms,
            'currencies' => array_map(fn (Currency $currency): array => [
                'value' => $currency->value,
                'label' => $currency->label(),
                'digits' => $currency->minorUnitDigits(),
            ], Currency::cases()),
            'priorities' => array_map(fn (ProjectPriority $priority): array => [
                'value' => $priority->value,
                'label' => $priority->label(),
            ], ProjectPriority::cases()),
        ]);
    }

    /** @return list<array{value: string, label: string}> */
    private function statuses(): array
    {
        return array_map(fn (ProjectStatus $status): array => [
            'value' => $status->value,
            'label' => $status->label(),
        ], ProjectStatus::cases());
    }

    /** @return ProjectRoom */
    private function room(Room $room): array
    {
        return ['id' => $room->id, 'name' => $room->name, 'archived' => $room->archived_at !== null];
    }

    /** @return ProjectSummary */
    private function summary(Project $project): array
    {
        return [
            'id' => $project->id,
            'title' => $project->title,
            'status' => $project->status->value,
            'status_label' => $project->status->label(),
            'priority' => $project->priority->value,
            'priority_label' => $project->priority->label(),
            'budget' => $project->budgetAmount(),
            'currency' => $project->currency->value,
            'archived' => $project->archived_at !== null,
            'room' => $project->room === null ? null : $this->room($project->room),
        ];
    }

    /** @return ProjectDetail */
    private function detail(Project $project): array
    {
        $project->load('room:id,name,archived_at');

        return [
            ...$this->summary($project),
            'scope' => $project->scope,
            'notes' => $project->notes,
            'target_start_date' => $project->target_start_date,
            'target_end_date' => $project->target_end_date,
        ];
    }
}
