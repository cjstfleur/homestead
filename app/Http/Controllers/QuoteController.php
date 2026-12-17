<?php

namespace App\Http\Controllers;

use App\Actions\DescribeCommitments;
use App\Actions\DescribeDocuments;
use App\Actions\DescribeQuote;
use App\Actions\ListQuotes;
use App\Concerns\SearchesLiteralText;
use App\Enums\Coverage;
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
        $items = $request->estimateItems();

        $quote = DB::transaction(function () use ($property, $project, $attributes, $estimate, $items): Quote {
            $this->lockActiveProject($property, $project);
            $this->validateContractor($property, $attributes['contractor_id']);
            $this->validateManualStatus($attributes['status']);
            $this->validateStatus($attributes['status'], $estimate !== null);

            $quote = $project->quotes()->make($attributes);
            $quote->property_id = $property->id;
            $quote->save();

            if ($estimate !== null) {
                $quote->recordVersion($estimate, $items);
            }

            return $quote;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => $estimate === null ? __('Quote request added.') : __('Quote recorded.')]);

        return to_route('properties.projects.quotes.show', [$property, $project, $quote]);
    }

    /** Shows the current version; earlier versions have their own page. */
    public function show(
        Property $property, Project $project, Quote $quote,
        DescribeQuote $describeQuote, DescribeCommitments $describeCommitments, DescribeDocuments $describeDocuments,
    ): Response {
        return Inertia::render('quotes/Show', [
            'property' => $property->only('id', 'name'),
            'project' => ['id' => $project->id, 'title' => $project->title, 'archived' => $project->archived_at !== null],
            'quote' => $describeQuote($property, $quote),
            'acceptance' => $describeCommitments->forQuote($property, $project, $quote),
            'documents' => $describeDocuments->forQuote($quote, $quote->currentVersion),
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
        $items = $request->estimateItems();

        DB::transaction(function () use ($property, $project, $quote, $attributes, $estimate, $items): void {
            $this->lockActiveProject($property, $project);
            $current = $project->quotes()->whereKey($quote->id)->lockForUpdate()->firstOrFail();
            $priced = $current->current_version_id !== null;

            if ($priced && $estimate !== null) {
                throw ValidationException::withMessages(['amount' => __('This quote already has a recorded estimate. Record a revision instead.')]);
            }

            if ($priced && $attributes['contractor_id'] !== $current->contractor_id) {
                throw ValidationException::withMessages(['contractor_id' => __('The contractor cannot change after an estimate is recorded.')]);
            }

            // Revisions are received in order, so the first version has the earliest received date.
            $receivedOn = $current->versions()->min('received_on');

            if ($receivedOn !== null && $attributes['requested_on'] !== null && $attributes['requested_on'] > $receivedOn) {
                throw ValidationException::withMessages(['requested_on' => __('The request date must be on or before the received date, :date.', ['date' => $receivedOn])]);
            }

            $this->validateContractor($property, $attributes['contractor_id'], $current->contractor_id);
            $this->validateManualStatus($attributes['status'], $current);
            $this->validateStatus($attributes['status'], $priced || $estimate !== null);

            $current->update($attributes);

            if ($estimate !== null) {
                $current->recordVersion($estimate, $items);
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

    /**
     * Accepted is set only by accepting a version. A quote that holds a current
     * commitment keeps it, so its amount stays counted while it is committed.
     */
    private function validateManualStatus(QuoteStatus $status, ?Quote $quote = null): void
    {
        if (! $status->isManual() && $quote?->status !== $status) {
            throw ValidationException::withMessages(['status' => __('Accept a priced version from the quote page to mark the quote accepted.')]);
        }

        if ($quote === null || $status === QuoteStatus::Accepted) {
            return;
        }

        $package = $quote->project->workPackages()
            ->whereHas('currentAcceptance', fn ($acceptance) => $acceptance->where('quote_id', $quote->id))
            ->value('name');

        if ($package !== null) {
            throw ValidationException::withMessages(['status' => __('This quote is the current commitment for :package, so it stays accepted.', ['package' => $package])]);
        }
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
            'quote' => $quote === null ? null : app(DescribeQuote::class)($property, $quote),
            'contractors' => $contractors,
            'statuses' => array_values(array_filter(
                ListQuotes::statuses(),
                fn (array $option): bool => QuoteStatus::from($option['value'])->isManual() || $option['value'] === $quote?->status->value,
            )),
            'currencies' => Currency::options(),
            'coverages' => Coverage::options(),
            'today' => now($property->timezone)->toDateString(),
        ]);
    }
}
