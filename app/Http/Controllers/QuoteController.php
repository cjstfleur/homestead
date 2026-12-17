<?php

namespace App\Http\Controllers;

use App\Actions\DescribeQuote;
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
    public function show(Property $property, Project $project, Quote $quote, DescribeQuote $describeQuote): Response
    {
        return Inertia::render('quotes/Show', [
            'property' => $property->only('id', 'name'),
            'project' => ['id' => $project->id, 'title' => $project->title, 'archived' => $project->archived_at !== null],
            'quote' => $describeQuote($property, $quote),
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
            'statuses' => ListQuotes::statuses(),
            'currencies' => Currency::options(),
            'today' => now($property->timezone)->toDateString(),
        ]);
    }
}
