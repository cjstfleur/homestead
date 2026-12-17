<?php

namespace App\Http\Controllers;

use App\Actions\DescribeCommitments;
use App\Actions\DescribeDocuments;
use App\Actions\DescribeQuote;
use App\Enums\Coverage;
use App\Enums\Currency;
use App\Http\Requests\QuoteVersionRequest;
use App\Models\Project;
use App\Models\Property;
use App\Models\Quote;
use App\Models\QuoteVersion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Revisions of a priced estimate. Each revision appends the next numbered
 * version and becomes current; earlier versions stay unchanged and readable.
 */
class QuoteVersionController extends Controller
{
    public function create(Property $property, Project $project, Quote $quote, DescribeQuote $describeQuote): Response|RedirectResponse
    {
        abort_if($project->archived_at !== null, 404);

        if ($quote->current_version_id === null) {
            return to_route('properties.projects.quotes.edit', [$property, $project, $quote]);
        }

        return Inertia::render('quotes/Revise', [
            'property' => $property->only('id', 'name'),
            'project' => ['id' => $project->id, 'title' => $project->title],
            'quote' => $describeQuote($property, $quote),
            'currencies' => Currency::options(),
            'coverages' => Coverage::options(),
            'today' => now($property->timezone)->toDateString(),
        ]);
    }

    public function store(QuoteVersionRequest $request, Property $property, Project $project, Quote $quote): RedirectResponse
    {
        $estimate = $request->estimateAttributes();
        $items = $request->estimateItems();
        $baseVersion = $request->baseVersion();

        $version = DB::transaction(function () use ($property, $project, $quote, $estimate, $items, $baseVersion): QuoteVersion {
            if (! $property->projects()->active()->whereKey($project->id)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['base_version' => __('This project has been archived. Its quotes are read-only.')]);
            }

            $current = $project->quotes()->whereKey($quote->id)->lockForUpdate()->firstOrFail();
            $latest = $current->currentVersion;

            if ($latest === null) {
                throw ValidationException::withMessages(['base_version' => __('Record the first estimate from the quote form before revising it.')]);
            }

            if ($latest->version !== $baseVersion) {
                throw ValidationException::withMessages(['base_version' => __('Version :version was recorded while you were editing. Review it, then revise again.', ['version' => $latest->version])]);
            }

            if ($estimate['received_on'] < $latest->received_on) {
                throw ValidationException::withMessages(['received_on' => __('The received date must be on or after version :version’s received date, :date.', ['version' => $latest->version, 'date' => $latest->received_on])]);
            }

            return $current->recordVersion($estimate, $items);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Revision recorded as version :version.', ['version' => $version->version])]);

        return to_route('properties.projects.quotes.show', [$property, $project, $quote]);
    }

    /** Shows one recorded version, current or historical, exactly as it was recorded. */
    public function show(
        Property $property, Project $project, Quote $quote, QuoteVersion $version,
        DescribeQuote $describeQuote, DescribeCommitments $describeCommitments, DescribeDocuments $describeDocuments,
    ): Response {
        return Inertia::render('quotes/Show', [
            'property' => $property->only('id', 'name'),
            'project' => ['id' => $project->id, 'title' => $project->title, 'archived' => $project->archived_at !== null],
            'quote' => $describeQuote($property, $quote, $version),
            'acceptance' => $describeCommitments->forQuote($property, $project, $quote),
            'documents' => $describeDocuments->forQuote($quote, $version),
        ]);
    }
}
