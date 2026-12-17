<?php

namespace App\Http\Controllers;

use App\Actions\DescribeDocuments;
use App\Actions\ListQuotes;
use App\Concerns\SearchesLiteralText;
use App\Http\Requests\ContractorRequest;
use App\Models\Contractor;
use App\Models\Project;
use App\Models\Property;
use App\Models\Quote;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * @phpstan-import-type QuoteSummary from ListQuotes
 *
 * @phpstan-type ContractorDetail array{
 *     id: int, business_name: string, contact_name: ?string, phone: ?string,
 *     email: ?string, website: ?string, trade: ?string, notes: ?string, rating: ?int,
 *     license_details: ?string, license_verified_on: ?string, insurance_details: ?string,
 *     insurance_verified_on: ?string, archived_at: ?string
 * }
 */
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

        $fold = $this->caseFoldFunction($contractors->getRelated()->getConnection());
        $page = $contractors->orderByRaw("$fold(business_name) $sort")->orderBy('id')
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

    public function show(Property $property, Contractor $contractor, DescribeDocuments $describeDocuments): Response
    {
        return Inertia::render('contractors/Show', [
            'property' => $property->only('id', 'name'),
            'contractor' => $this->detail($contractor),
            'related' => $this->related($property, $contractor),
            'documents' => $describeDocuments->forContractor($contractor),
        ]);
    }

    public function edit(Property $property, Contractor $contractor): Response|RedirectResponse
    {
        if ($contractor->archived_at !== null) {
            return $this->archivedProfile($property, $contractor);
        }

        return $this->form($property, $contractor);
    }

    public function update(ContractorRequest $request, Property $property, Contractor $contractor): RedirectResponse
    {
        $active = $property->contractors()->active()->whereKey($contractor->id);
        $updated = $active->update($request->validated());

        if ($updated === 0 && ! $active->exists()) {
            return $this->archivedProfile($property, $contractor);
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

    private function archivedProfile(Property $property, Contractor $contractor): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => __('This contractor has been archived. The profile is read-only.')]);

        return to_route('properties.contractors.show', [$property, $contractor]);
    }

    /**
     * Get the contractor's projects and most recent quotes, including archived records.
     *
     * @return array{
     *     quote_count: int,
     *     quotes: list<QuoteSummary>,
     *     projects: list<array{id: int, title: string, status_label: string, archived: bool, quote_count: int}>
     * }
     */
    private function related(Property $property, Contractor $contractor): array
    {
        $today = now($property->timezone)->toDateString();
        $quotes = fn () => $contractor->quotes()->where('property_id', $property->id);
        $fold = $this->caseFoldFunction($property->getConnection());

        return [
            'quote_count' => $quotes()->count(),
            'quotes' => array_values($quotes()
                ->with(['contractor:id,business_name,archived_at', 'project:id,title,archived_at', 'currentVersion'])
                ->orderByDesc('id')->limit(5)->get()
                ->map(fn (Quote $quote): array => ListQuotes::summary($quote, $today))->all()),
            'projects' => array_values($property->projects()
                ->whereIn('id', $quotes()->select('project_id'))
                ->withCount(['quotes' => fn (Builder $query) => $query->where('contractor_id', $contractor->id)])
                ->orderByRaw("$fold(title)")->orderBy('id')
                ->get(['id', 'title', 'status', 'archived_at'])
                ->map(fn (Project $project): array => [
                    'id' => $project->id,
                    'title' => $project->title,
                    'status_label' => $project->status->label(),
                    'archived' => $project->archived_at !== null,
                    'quote_count' => (int) $project->getAttribute('quotes_count'),
                ])->all()),
        ];
    }

    /** @return ContractorDetail */
    private function detail(Contractor $contractor): array
    {
        return [
            'id' => $contractor->id,
            'business_name' => $contractor->business_name,
            'contact_name' => $contractor->contact_name,
            'phone' => $contractor->phone,
            'email' => $contractor->email,
            'website' => $contractor->website,
            'trade' => $contractor->trade,
            'notes' => $contractor->notes,
            'rating' => $contractor->rating,
            'license_details' => $contractor->license_details,
            'license_verified_on' => $contractor->license_verified_on?->toDateString(),
            'insurance_details' => $contractor->insurance_details,
            'insurance_verified_on' => $contractor->insurance_verified_on?->toDateString(),
            'archived_at' => $contractor->archived_at?->toISOString(),
        ];
    }
}
