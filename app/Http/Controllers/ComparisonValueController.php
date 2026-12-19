<?php

namespace App\Http\Controllers;

use App\Http\Requests\ComparisonValuesRequest;
use App\Models\ComparisonCriterion;
use App\Models\ComparisonValue;
use App\Models\Project;
use App\Models\Property;
use App\Models\Quote;
use App\Models\QuoteVersion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Records the answers to a project's comparison criteria for one quote version.
 * Answers annotate the version for comparison and never change its recorded
 * terms. Each criterion has at most one answer per version; an empty or
 * Unknown answer clears it, so it reads Unknown again.
 */
class ComparisonValueController extends Controller
{
    public function update(ComparisonValuesRequest $request, Property $property, Project $project, Quote $quote, QuoteVersion $version): RedirectResponse
    {
        $answers = $request->answers();

        DB::transaction(function () use ($property, $project, $quote, $version, $answers): void {
            if (! $property->projects()->active()->whereKey($project->id)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['values' => __('This project has been archived. Its comparison criteria are read-only.')]);
            }

            $criteria = $project->comparisonCriteria()->get()->keyBy('id');
            $changes = [];

            foreach ($answers as $index => $answer) {
                $criterion = $criteria->get($answer['criterion_id']);

                if (! $criterion instanceof ComparisonCriterion) {
                    throw ValidationException::withMessages(["values.$index.criterion_id" => __('Choose criteria of this project. A criterion may have been removed; reload the page.')]);
                }

                $value = $criterion->normalize($answer['value']);
                $message = $value === null ? null : $criterion->invalidValueMessage($value);

                if ($message !== null) {
                    throw ValidationException::withMessages(["values.$index.value" => $message]);
                }

                $changes[$criterion->id] = $value;
            }

            foreach ($changes as $criterionId => $value) {
                $this->record($project, $quote, $version, $criterionId, $value);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Criteria saved for :contractor, version :version.', [
            'contractor' => $quote->contractor->business_name,
            'version' => $version->version,
        ])]);

        return redirect()->back(fallback: route('properties.projects.quotes.compare', [$property, $project]));
    }

    private function record(Project $project, Quote $quote, QuoteVersion $version, int $criterionId, ?string $value): void
    {
        $existing = ComparisonValue::query()
            ->where('comparison_criterion_id', $criterionId)
            ->where('quote_version_id', $version->id);

        if ($value === null) {
            $existing->delete();

            return;
        }

        $answer = $existing->first() ?? new ComparisonValue;
        $answer->forceFill([
            'project_id' => $project->id,
            'comparison_criterion_id' => $criterionId,
            'quote_id' => $quote->id,
            'quote_version_id' => $version->id,
            'value' => $value,
        ])->save();
    }
}
