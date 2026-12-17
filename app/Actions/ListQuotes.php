<?php

namespace App\Actions;

use App\Concerns\SearchesLiteralText;
use App\Enums\QuoteStatus;
use App\Models\Project;
use App\Models\Property;
use App\Models\Quote;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Lists quotes for a property, or for one project when given.
 *
 * @phpstan-type Option array{value: string, label: string}
 * @phpstan-type QuoteSummary array{
 *     id: int, project_id: int, title: string, status: string, status_label: string,
 *     requested_on: ?string, amount: ?string, currency: ?string, version: ?int,
 *     received_on: ?string, expires_on: ?string, expiry: ?string,
 *     contractor: array{id: int, name: string, archived: bool},
 *     project: array{id: int, title: string, archived: bool}
 * }
 * @phpstan-type QuoteFilters array{search: string, status: string, contractor: string, project: string, sort: string}
 * @phpstan-type QuoteList array{
 *     quotes: LengthAwarePaginator<int, QuoteSummary>, filters: QuoteFilters,
 *     statuses: list<Option>, contractors: list<Option>, projects: list<Option>
 * }
 */
class ListQuotes
{
    use SearchesLiteralText;

    /** @return QuoteList */
    public function __invoke(Request $request, Property $property, ?Project $project = null): array
    {
        $statuses = self::statuses();
        $contractors = $this->contractors($property);
        $projects = $project === null ? app(ListTasks::class)->projects($property) : [];
        $filters = [
            'search' => $this->searchText($request),
            'status' => $this->filter($request, 'status', array_column($statuses, 'value')),
            'contractor' => $this->filter($request, 'contractor', array_column($contractors, 'value')),
            'project' => $this->filter($request, 'project', array_column($projects, 'value')),
            'sort' => match ($request->query('sort')) {
                'oldest' => 'oldest',
                'title' => 'title',
                default => 'newest',
            },
        ];
        $query = $property->quotes()->with([
            'contractor:id,business_name,archived_at',
            'project:id,title,archived_at',
            'currentVersion:id,quote_id,version,amount_minor,currency,received_on,expires_on',
        ]);

        if ($project !== null) {
            $query->where('project_id', $project->id);
        } elseif ($filters['project'] !== 'all') {
            $query->where('project_id', (int) $filters['project']);
        }

        if ($filters['contractor'] !== 'all') {
            $query->where('contractor_id', (int) $filters['contractor']);
        }

        if ($filters['status'] !== 'all') {
            $query->where('status', $filters['status']);
        }

        if ($filters['search'] !== '') {
            $query->where(function (Builder $query) use ($filters): void {
                $this->filterLiteralText($query, 'title', $filters['search']);
                $query->orWhereHas('contractor', fn (Builder $contractor) => $this->filterLiteralText($contractor, 'business_name', $filters['search']));
            });
        }

        match ($filters['sort']) {
            'oldest' => $query->orderBy('id'),
            'title' => $query->orderByRaw('lower(title) asc')->orderBy('id'),
            'newest' => $query->orderByDesc('id'),
        };

        $today = now($property->timezone)->toDateString();
        $page = $query->paginate(15, ['id', 'project_id', 'contractor_id', 'current_version_id', 'title', 'status', 'requested_on'])
            ->appends($project === null ? $filters : ['tab' => 'quotes', ...$filters]);

        return [
            'quotes' => $page->through(fn (Quote $quote): array => self::summary($quote, $today)),
            'filters' => $filters,
            'statuses' => $statuses,
            'contractors' => $contractors,
            'projects' => $projects,
        ];
    }

    /** @return QuoteSummary */
    public static function summary(Quote $quote, string $today): array
    {
        $version = $quote->currentVersion;

        return [
            'id' => $quote->id,
            'project_id' => $quote->project_id,
            'title' => $quote->title,
            'status' => $quote->status->value,
            'status_label' => $quote->status->label(),
            'requested_on' => $quote->requested_on,
            'amount' => $version?->amount(),
            'currency' => $version?->currency->value,
            'version' => $version?->version,
            'received_on' => $version?->received_on,
            'expires_on' => $version?->expires_on,
            'expiry' => $quote->expiry($today),
            'contractor' => [
                'id' => $quote->contractor->id,
                'name' => $quote->contractor->business_name,
                'archived' => $quote->contractor->archived_at !== null,
            ],
            'project' => [
                'id' => $quote->project->id,
                'title' => $quote->project->title,
                'archived' => $quote->project->archived_at !== null,
            ],
        ];
    }

    /** @return list<Option> */
    public static function statuses(): array
    {
        return array_map(fn (QuoteStatus $status): array => [
            'value' => $status->value,
            'label' => $status->label(),
        ], QuoteStatus::cases());
    }

    /** @return list<Option> */
    private function contractors(Property $property): array
    {
        $fold = $this->caseFoldFunction($property->getConnection());

        return array_values($property->contractors()->orderByRaw("$fold(business_name)")->orderBy('id')
            ->get(['id', 'business_name', 'archived_at'])
            ->map(fn ($contractor): array => [
                'value' => (string) $contractor->id,
                'label' => $contractor->archived_at === null
                    ? $contractor->business_name
                    : __(':name (archived)', ['name' => $contractor->business_name]),
            ])->all());
    }

    /** @param list<string> $allowed */
    private function filter(Request $request, string $key, array $allowed): string
    {
        $value = $request->query($key);

        return is_string($value) && in_array($value, $allowed, true) ? $value : 'all';
    }
}
