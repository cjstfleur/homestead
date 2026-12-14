<?php

namespace App\Http\Controllers;

use App\Concerns\SearchesLiteralText;
use App\Http\Requests\RoomRequest;
use App\Models\Property;
use App\Models\Room;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RoomController extends Controller
{
    use SearchesLiteralText;

    public function index(Request $request, Property $property): Response
    {
        $search = $this->searchText($request);
        $status = match ($request->query('status')) {
            'all' => 'all',
            'archived' => 'archived',
            default => 'active',
        };
        $sort = $request->query('sort') === 'desc' ? 'desc' : 'asc';
        $filters = ['search' => $search, 'status' => $status, 'sort' => $sort];

        $rooms = $property->rooms();

        match ($status) {
            'active' => $rooms->active(),
            'archived' => $rooms->whereNotNull('archived_at'),
            'all' => null,
        };

        $this->filterLiteralText($rooms->getQuery(), 'name', $search);

        return Inertia::render('properties/Rooms', [
            'property' => $property->only('id', 'name'),
            'rooms' => $rooms->orderByRaw("lower(name) $sort")
                ->orderBy('id')
                ->paginate(15, ['id', 'name', 'archived_at'])
                ->appends($filters),
            'filters' => $filters,
        ]);
    }

    public function store(RoomRequest $request, Property $property): RedirectResponse
    {
        $property->rooms()->create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Area added.')]);

        return to_route('properties.rooms.index', $property);
    }

    public function update(RoomRequest $request, Property $property, Room $room): RedirectResponse
    {
        $updated = $property->rooms()->active()->whereKey($room->id)->update($request->validated());

        if ($updated === 0) {
            throw ValidationException::withMessages([
                'name' => __('This area has been archived.'),
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Area updated.')]);

        return to_route('properties.rooms.index', $property);
    }

    public function archive(Property $property, Room $room): RedirectResponse
    {
        $property->rooms()->active()->whereKey($room->id)->update(['archived_at' => now()]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Area archived.')]);

        return to_route('properties.rooms.index', $property);
    }
}
