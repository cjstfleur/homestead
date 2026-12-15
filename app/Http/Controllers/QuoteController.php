<?php

namespace App\Http\Controllers;

use App\Actions\ListQuotes;
use App\Concerns\SearchesLiteralText;
use App\Enums\Currency;
use App\Enums\QuoteStatus;
use App\Http\Requests\QuoteRequest;
use App\Models\Project;
use App\Models\Property;
use App\Models\Quote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * @phpstan-import-type QuoteSummary from ListQuotes
 *
 * @phpstan-type QuoteEstimate array{
 *     version: int, amount: string, currency: string, received_on: string, expires_on: ?string,
 *     estimated_duration: ?string, estimated_start_on: ?string, deposit_terms: ?string,
 *     payment_terms: ?string, warranty: ?string, scope: ?string, exclusions: ?string, recorded_at: ?string
 * }
 * @phpstan-type QuoteDetail array{
 *     id: int, project_id: int, title: string, status: string, status_label: string,
 *     requested_on: ?string, amount: ?string, currency: ?string, version: ?int,
 *     received_on: ?string, expires_on: ?string, expiry: ?string,
 *     contractor: array{id: int, name: string, archived: bool},
 *     project: array{id: int, title: string, archived: bool},
 *     notes: ?string, estimate: ?QuoteEstimate
 * }
 */
class QuoteController extends Controller
{
    use SearchesLiteralText;

    /** Property-wide list, such as the outstanding requests linked from the overview. */
    public function index(Request $request, Property $property, ListQuotes $listQuotes): Response|RedirectResponse
    {
        $list = $listQuotes($request, $property);
        $page = $list['quotes'];

        if ($page->currentPage() > $page->lastPage()) {
            return redirect()->to($page->url($page->lastPage()));
        }

        return Inertia::render('quotes/Index', [
            'property' => $property->only('id', 'name'),
            'quoteList' => $list,
        ]);
    }

    public function create(Property $property, Project $project): Response
    {
        abort_if($project->archived_at !== null, 404);

        return $this->form($property, $project);
    }

    public function store(QuoteRequest $request, Property $property, Project $project): RedirectResponse
    {
        $attributes = $request->quoteAttributes();
        $estimate = $request->estimateAttributes();

        $quote = DB::transaction(function () use ($property, $project, $attributes, $estimate): Quote {
            $this->lockActiveProject($property, $project);
            $this->validateContractor($property, $attributes['contractor_id']);
            $this->validateStatus($attributes['status'], $estimate !== null);

            $quote = $project->quotes()->make($attributes);
            $quote->property_id = $property->id;
            $quote->save();

            if ($estimate !== null) {
                $this->recordEstimate($quote, $estimate);
            }

            return $quote;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => $estimate === null ? __('Quote request added.') : __('Quote recorded.')]);

        return to_route('properties.projects.quotes.show', [$property, $project, $quote]);
    }

    public function show(Property $property, Project $project, Quote $quote): Response
    {
        return Inertia::render('quotes/Show', [
            'property' => $property->only('id', 'name'),
            'project' => ['id' => $project->id, 'title' => $project->title, 'archived' => $project->archived_at !== null],
            'quote' => $this->detail($property, $quote),
        ]);
    }

    public function edit(Property $property, Project $project, Quote $quote): Response
    {
        abort_if($project->archived_at !== null, 404);

        return $this->form($property, $project, $quote);
    }

    public function update(QuoteRequest $request, Property $property, Project $project, Quote $quote): RedirectResponse
    {
        $attributes = $request->quoteAttributes();
        $estimate = $request->estimateAttributes();

        DB::transaction(function () use ($property, $project, $quote, $attributes, $estimate): void {
            $this->lockActiveProject($property, $project);
            $current = $project->quotes()->whereKey($quote->id)->with('currentVersion')->lockForUpdate()->firstOrFail();
            $priced = $current->current_version_id !== null;

            if ($priced && $estimate !== null) {
                throw ValidationException::withMessages(['amount' => __('This quote already has a recorded estimate. It cannot be changed.')]);
            }

            if ($priced && $attributes['contractor_id'] !== $current->contractor_id) {
                throw ValidationException::withMessages(['contractor_id' => __('The contractor cannot change after an estimate is recorded.')]);
            }

            $receivedOn = $current->currentVersion?->received_on;

            if ($receivedOn !== null && $attributes['requested_on'] !== null && $attributes['requested_on'] > $receivedOn) {
                throw ValidationException::withMessages(['requested_on' => __('The request date must be on or before the received date, :date.', ['date' => $receivedOn])]);
            }

            $this->validateContractor($property, $attributes['contractor_id'], $current->contractor_id);
            $this->validateStatus($attributes['status'], $priced || $estimate !== null);

            $current->update($attributes);

            if ($estimate !== null) {
                $this->recordEstimate($current, $estimate);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => $estimate === null ? __('Quote updated.') : __('Estimate recorded.')]);

        return to_route('properties.projects.quotes.show', [$property, $project, $quote]);
    }

    private function lockActiveProject(Property $property, Project $project): void
    {
        $active = $property->projects()->active()->whereKey($project->id)->lockForUpdate()->exists();

        if (! $active) {
            throw ValidationException::withMessages(['title' => __('This project has been archived. Its quotes are read-only.')]);
        }
    }

    private function validateContractor(Property $property, int $contractorId, ?int $currentContractorId = null): void
    {
        $allowed = $contractorId === $currentContractorId
            || $property->contractors()->active()->whereKey($contractorId)->lockForUpdate()->exists();

        if (! $allowed) {
            throw ValidationException::withMessages(['contractor_id' => __('Choose an active contractor for this property.')]);
        }
    }

    private function validateStatus(QuoteStatus $status, bool $priced): void
    {
        if ($status->requiresPrice() && ! $priced) {
            throw ValidationException::withMessages(['status' => __('Record the quoted price before marking the quote :status.', ['status' => mb_strtolower($status->label())])]);
        }

        if (! $status->allowsPrice() && $priced) {
            throw ValidationException::withMessages(['status' => __('A quote with a recorded price cannot return to Requested.')]);
        }
    }

    /** @param array<string, mixed> $estimate */
    private function recordEstimate(Quote $quote, array $estimate): void
    {
        $version = $quote->versions()->create([...$estimate, 'version' => 1]);
        $quote->forceFill(['current_version_id' => $version->id])->save();
    }

    private function form(Property $property, Project $project, ?Quote $quote = null): Response
    {
        $fold = $this->caseFoldFunction($property->getConnection());
        $contractors = $property->contractors()
            ->where(fn ($query) => $query->whereNull('archived_at')->orWhere('id', $quote?->contractor_id))
            ->orderByRaw("$fold(business_name)")->orderBy('id')
            ->get(['id', 'business_name', 'archived_at'])
            ->map(fn ($contractor): array => [
                'id' => $contractor->id,
                'name' => $contractor->business_name,
                'archived' => $contractor->archived_at !== null,
            ])->values();

        return Inertia::render('quotes/Form', [
            'property' => $property->only('id', 'name'),
            'project' => ['id' => $project->id, 'title' => $project->title],
            'defaultCurrency' => $property->currency->value,
            'quote' => $quote === null ? null : $this->detail($property, $quote),
            'contractors' => $contractors,
            'statuses' => ListQuotes::statuses(),
            'currencies' => array_map(fn (Currency $currency): array => [
                'value' => $currency->value,
                'label' => $currency->label(),
                'digits' => $currency->minorUnitDigits(),
            ], Currency::cases()),
            'today' => now($property->timezone)->toDateString(),
        ]);
    }

    /** @return QuoteDetail */
    private function detail(Property $property, Quote $quote): array
    {
        $quote->load(['contractor:id,business_name,archived_at', 'project:id,title,archived_at', 'currentVersion']);
        $version = $quote->currentVersion;

        return [
            ...ListQuotes::summary($quote, now($property->timezone)->toDateString()),
            'notes' => $quote->notes,
            'estimate' => $version === null ? null : [
                'version' => $version->version,
                'amount' => $version->amount(),
                'currency' => $version->currency->value,
                'received_on' => $version->received_on,
                'expires_on' => $version->expires_on,
                'estimated_duration' => $version->estimated_duration,
                'estimated_start_on' => $version->estimated_start_on,
                'deposit_terms' => $version->deposit_terms,
                'payment_terms' => $version->payment_terms,
                'warranty' => $version->warranty,
                'scope' => $version->scope,
                'exclusions' => $version->exclusions,
                'recorded_at' => $version->created_at?->toIso8601String(),
            ],
        ];
    }
}
