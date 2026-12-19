<?php

namespace App\Http\Controllers;

use App\Http\Requests\ComparisonCriterionPositionRequest;
use App\Http\Requests\ComparisonCriterionRequest;
use App\Models\ComparisonCriterion;
use App\Models\Project;
use App\Models\Property;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Manages a project's own comparison criteria: their labels, answer types and
 * display order. Every change locks the project, so positions stay sequential.
 * Criteria of archived projects are read-only.
 */
class ComparisonCriterionController extends Controller
{
    public function store(ComparisonCriterionRequest $request, Property $property, Project $project): RedirectResponse
    {
        $label = $request->label();
        $type = $request->type();

        DB::transaction(function () use ($property, $project, $label, $type): void {
            $this->lockActiveProject($property, $project);
            $criteria = $this->ordered($project);

            if ($criteria->count() >= ComparisonCriterion::MAX_PER_PROJECT) {
                throw ValidationException::withMessages(['label' => __('A project can have at most :max criteria.', ['max' => ComparisonCriterion::MAX_PER_PROJECT])]);
            }

            $this->validateUniqueLabel($criteria, $label);

            $criterion = $project->comparisonCriteria()->make(['label' => $label, 'type' => $type]);
            $criterion->property_id = $property->id;
            $criterion->position = $criteria->count() + 1;
            $criterion->save();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Criterion added.')]);

        return $this->backToComparison($property, $project);
    }

    public function update(ComparisonCriterionRequest $request, Property $property, Project $project, ComparisonCriterion $comparisonCriterion): RedirectResponse
    {
        $label = $request->label();
        $type = $request->type();

        DB::transaction(function () use ($property, $project, $comparisonCriterion, $label, $type): void {
            $this->lockActiveProject($property, $project);
            $criteria = $this->ordered($project);
            $current = $criteria->firstWhere('id', $comparisonCriterion->id);

            if ($current === null) {
                throw ValidationException::withMessages(['label' => __('This criterion has been removed.')]);
            }

            $this->validateUniqueLabel($criteria, $label, $current);

            if ($type !== $current->type && $current->values()->exists()) {
                throw ValidationException::withMessages(['type' => __('The type cannot change after answers are recorded. Clear its answers first, or add a new criterion.')]);
            }

            $current->update(['label' => $label, 'type' => $type]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Criterion updated.')]);

        return $this->backToComparison($property, $project);
    }

    /** Moves the criterion to a position in the project's order; the others keep their relative order. */
    public function position(ComparisonCriterionPositionRequest $request, Property $property, Project $project, ComparisonCriterion $comparisonCriterion): RedirectResponse
    {
        $position = $request->position();

        DB::transaction(function () use ($property, $project, $comparisonCriterion, $position): void {
            $this->lockActiveProject($property, $project);
            $criteria = $this->ordered($project);
            $current = $criteria->firstWhere('id', $comparisonCriterion->id);

            if ($current === null) {
                throw ValidationException::withMessages(['position' => __('This criterion has been removed.')]);
            }

            if ($position > $criteria->count()) {
                throw ValidationException::withMessages(['position' => __('Choose a position from 1 to :count.', ['count' => $criteria->count()])]);
            }

            $others = $criteria->reject(fn (ComparisonCriterion $criterion): bool => $criterion->id === $current->id)->values();
            $others->splice($position - 1, 0, [$current]);
            $this->renumber($others);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Criteria order saved.')]);

        return $this->backToComparison($property, $project);
    }

    /** Removes the criterion and every answer recorded for it. */
    public function destroy(Property $property, Project $project, ComparisonCriterion $comparisonCriterion): RedirectResponse
    {
        DB::transaction(function () use ($property, $project, $comparisonCriterion): void {
            $this->lockActiveProject($property, $project);
            $project->comparisonCriteria()->whereKey($comparisonCriterion->id)->delete();
            $this->renumber($this->ordered($project));
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Criterion removed.')]);

        return $this->backToComparison($property, $project);
    }

    private function lockActiveProject(Property $property, Project $project): void
    {
        $active = $property->projects()->active()->whereKey($project->id)->lockForUpdate()->exists();

        if (! $active) {
            throw ValidationException::withMessages(['label' => __('This project has been archived. Its comparison criteria are read-only.')]);
        }
    }

    /** @return Collection<int, ComparisonCriterion> */
    private function ordered(Project $project): Collection
    {
        return $project->comparisonCriteria()->orderBy('position')->orderBy('id')->get()->toBase();
    }

    /**
     * Labels are unique within a project, ignoring case.
     *
     * @param  Collection<int, ComparisonCriterion>  $criteria
     */
    private function validateUniqueLabel(Collection $criteria, string $label, ?ComparisonCriterion $except = null): void
    {
        $folded = mb_convert_case($label, MB_CASE_FOLD, 'UTF-8');
        $duplicate = $criteria->first(fn (ComparisonCriterion $criterion): bool => $criterion->id !== $except?->id
            && mb_convert_case($criterion->label, MB_CASE_FOLD, 'UTF-8') === $folded);

        if ($duplicate !== null) {
            throw ValidationException::withMessages(['label' => __('This project already has a criterion named :label.', ['label' => $duplicate->label])]);
        }
    }

    /** @param  Collection<int, ComparisonCriterion>  $criteria */
    private function renumber(Collection $criteria): void
    {
        $criteria->values()->each(function (ComparisonCriterion $criterion, int $index): void {
            if ($criterion->position !== $index + 1) {
                $criterion->forceFill(['position' => $index + 1])->save();
            }
        });
    }

    private function backToComparison(Property $property, Project $project): RedirectResponse
    {
        return redirect()->back(fallback: route('properties.projects.quotes.compare', [$property, $project]));
    }
}
