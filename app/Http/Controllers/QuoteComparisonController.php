<?php

namespace App\Http\Controllers;

use App\Actions\CompareQuoteVersions;
use App\Enums\ComparisonCriterionType;
use App\Enums\Coverage;
use App\Models\ComparisonCriterion;
use App\Models\Project;
use App\Models\Property;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Side-by-side comparison of priced quote versions within one project. */
class QuoteComparisonController extends Controller
{
    public function show(Request $request, Property $property, Project $project, CompareQuoteVersions $compare): Response
    {
        return Inertia::render('quotes/Compare', [
            'property' => $property->only('id', 'name'),
            'project' => ['id' => $project->id, 'title' => $project->title, 'archived' => $project->archived_at !== null],
            ...$compare($property, $project, $request->query('versions')),
            'criterionTypes' => ComparisonCriterionType::options(),
            'coverages' => Coverage::options(),
            'criterionLimits' => [
                'label' => ComparisonCriterion::LABEL_MAX_LENGTH,
                'text' => ComparisonCriterion::TEXT_MAX_LENGTH,
                'count' => ComparisonCriterion::MAX_PER_PROJECT,
            ],
        ]);
    }
}
