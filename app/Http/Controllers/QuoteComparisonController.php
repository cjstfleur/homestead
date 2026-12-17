<?php

namespace App\Http\Controllers;

use App\Actions\CompareQuoteVersions;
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
            'maxVersions' => CompareQuoteVersions::MAX_VERSIONS,
            ...$compare($property, $project, $request->query('versions')),
        ]);
    }
}
