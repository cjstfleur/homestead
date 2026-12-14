<?php

namespace App\Http\Controllers;

use App\Concerns\SearchesLiteralText;
use App\Http\Requests\ContractorRequest;
use App\Models\Contractor;
use App\Models\Property;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ContractorController extends Controller
{
    use SearchesLiteralText;

    public function index(Request $request, Property $property): Response|RedirectResponse
    {
        $search = $this->searchText($request);
        $status = match ($request->query('status')) {
            'all' => 'all',
            'archived' => 'archived',
            default => 'active',
        };
        $sort = $request->query('sort') === 'desc' ? 'desc' : 'asc';
        $filters = ['search' => $search, 'status' => $status, 'sort' => $sort];
        $contractors = $property->contractors();

        match ($status) {
            'active' => $contractors->active(),
            'archived' => $contractors->whereNotNull('archived_at'),
            'all' => null,
        };

        if ($search !== '') {
            $contractors->where(function (Builder $query) use ($search): void {
                $this->filterLiteralText($query, 'business_name', $search);
                $query->orWhere(fn (Builder $contact) => $this->filterLiteralText($contact, 'contact_name', $search));
                $query->orWhere(fn (Builder $trade) => $this->filterLiteralText($trade, 'trade', $search));
            });
        }

        $page = $contractors->orderByRaw("lower(business_name) $sort")->orderBy('id')
            ->paginate(15, ['id', 'business_name', 'contact_name', 'trade', 'archived_at'])
            ->appends($filters);

        if ($page->currentPage() > $page->lastPage()) {
            return redirect()->to($page->url($page->lastPage()));
        }

        return Inertia::render('contractors/Index', [
            'property' => $property->only('id', 'name'),
            'contractors' => $page,
            'filters' => $filters,
        ]);
    }

    public function create(Property $property): Response
    {
        return $this->form($property);
    }

    public function store(ContractorRequest $request, Property $property): RedirectResponse
    {
        $contractor = $property->contractors()->create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Contractor added.')]);

        return to_route('properties.contractors.show', [$property, $contractor]);
    }

    public function show(Property $property, Contractor $contractor): Response
    {
        return Inertia::render('contractors/Show', [
            'property' => $property->only('id', 'name'),
            'contractor' => $this->detail($contractor),
        ]);
    }

    public function edit(Property $property, Contractor $contractor): Response
    {
        abort_if($contractor->archived_at !== null, 404);

        return $this->form($property, $contractor);
    }

    public function update(ContractorRequest $request, Property $property, Contractor $contractor): RedirectResponse
    {
        $active = $property->contractors()->active()->whereKey($contractor->id);
        $updated = $active->update($request->validated());

        if ($updated === 0 && ! $active->exists()) {
            throw ValidationException::withMessages([
                'business_name' => __('This contractor has been archived.'),
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Contractor updated.')]);

        return to_route('properties.contractors.show', [$property, $contractor]);
    }

    public function archive(Property $property, Contractor $contractor): RedirectResponse
    {
        $property->contractors()->active()->whereKey($contractor->id)->update(['archived_at' => now()]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Contractor archived.')]);

        return to_route('properties.contractors.show', [$property, $contractor]);
    }

    private function form(Property $property, ?Contractor $contractor = null): Response
    {
        return Inertia::render('contractors/Form', [
            'property' => $property->only('id', 'name'),
            'contractor' => $contractor === null ? null : $this->detail($contractor),
        ]);
    }

    /** @return array<string, mixed> */
    private function detail(Contractor $contractor): array
    {
        return array_intersect_key($contractor->attributesToArray(), array_flip([
            'id', 'business_name', 'contact_name', 'phone', 'email', 'website', 'trade',
            'notes', 'rating', 'license_details', 'license_verified_on', 'insurance_details',
            'insurance_verified_on', 'archived_at',
        ]));
    }
}
