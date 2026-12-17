<?php

namespace App\Http\Controllers;

use App\Enums\QuoteStatus;
use App\Http\Requests\QuoteAcceptanceRequest;
use App\Models\Project;
use App\Models\Property;
use App\Models\Quote;
use App\Models\QuoteAcceptance;
use App\Models\QuoteVersion;
use App\Models\WorkPackage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Accepts a specific priced quote version for a work package. The acceptance and
 * its timestamp are recorded and become the package's current commitment.
 * Replacing another commitment needs explicit confirmation; repeating an
 * acceptance changes nothing. Acceptance never records a payment.
 */
class QuoteAcceptanceController extends Controller
{
    public function store(QuoteAcceptanceRequest $request, Property $property, Project $project, Quote $quote, QuoteVersion $version): RedirectResponse
    {
        $packageId = $request->workPackageId();
        $packageName = $packageId === null ? $request->workPackageName() : null;
        $replaces = $request->replacesAcceptanceId();

        [$package, $recorded] = DB::transaction(function () use ($property, $project, $quote, $version, $packageId, $packageName, $replaces): array {
            // Every acceptance in a project locks the project row, so commitments change one at a time.
            if (! $property->projects()->active()->whereKey($project->id)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['version' => __('This project has been archived. Its quotes are read-only.')]);
            }

            $current = $project->quotes()->whereKey($quote->id)->lockForUpdate()->firstOrFail();
            $this->validateAcceptable($current, $version);

            $package = $packageId === null
                ? $this->packageNamed($project, (string) $packageName)
                : $project->workPackages()->whereKey($packageId)->first();

            if ($packageId !== null && $package === null) {
                throw ValidationException::withMessages(['work_package_id' => __('Choose a work package in this project.')]);
            }

            $commitment = $package?->currentAcceptance;

            if ($commitment !== null && $commitment->quote_version_id === $version->id) {
                return [$package, false];
            }

            if ($package !== null && $packageId === null) {
                throw ValidationException::withMessages(['work_package_name' => __('A work package named :name already exists. Choose it from the list.', ['name' => $package->name])]);
            }

            $this->validateQuoteNotCommittedElsewhere($project, $current, $package);

            if ($commitment?->id !== $replaces) {
                throw ValidationException::withMessages(['replaces_acceptance_id' => $commitment === null
                    ? __('The commitment you confirmed replacing has changed. Review the work package, then accept again.')
                    : $this->overlapMessage($package, $commitment)]);
            }

            if ($package === null) {
                $package = $project->workPackages()->make(['name' => $packageName]);
                $package->property_id = $property->id;
                $package->save();
            }

            $package->commit($version);
            $current->forceFill(['status' => QuoteStatus::Accepted])->save();

            return [$package, true];
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => $recorded
            ? __('Version :version accepted for :package.', ['version' => $version->version, 'package' => $package->name])
            : __('Version :version is already accepted for :package.', ['version' => $version->version, 'package' => $package->name])]);

        return to_route('properties.projects.quotes.show', [$property, $project, $quote]);
    }

    /** Only the current version of a quote that is still in play can be accepted. */
    private function validateAcceptable(Quote $quote, QuoteVersion $version): void
    {
        if ($quote->current_version_id !== $version->id) {
            $latest = $quote->currentVersion;

            throw ValidationException::withMessages(['version' => __('Version :version is not the current estimate. Review version :current, then accept it.', [
                'version' => $version->version,
                'current' => $latest?->version,
            ])]);
        }

        if (! $quote->status->allowsAcceptance()) {
            throw ValidationException::withMessages(['version' => __('This quote is :status. Change its status before accepting it.', ['status' => mb_strtolower($quote->status->label())])]);
        }
    }

    /**
     * Find an existing package by name, ignoring case, so a repeated submission
     * that named a new package finds the one the first submission created.
     */
    private function packageNamed(Project $project, string $name): ?WorkPackage
    {
        $folded = mb_convert_case($name, MB_CASE_FOLD, 'UTF-8');

        return $project->workPackages()->get()
            ->first(fn (WorkPackage $package): bool => mb_convert_case($package->name, MB_CASE_FOLD, 'UTF-8') === $folded);
    }

    /** A quote commits at most one package, so its amount is never counted twice. */
    private function validateQuoteNotCommittedElsewhere(Project $project, Quote $quote, ?WorkPackage $package): void
    {
        $committed = $project->workPackages()
            ->whereHas('currentAcceptance', fn ($acceptance) => $acceptance->where('quote_id', $quote->id))
            ->when($package !== null, fn ($query) => $query->whereKeyNot($package?->id))
            ->first();

        if ($committed !== null) {
            throw ValidationException::withMessages(['work_package_id' => __('This quote is already the commitment for :package. Accept its versions for that work package.', ['package' => $committed->name])]);
        }
    }

    private function overlapMessage(?WorkPackage $package, QuoteAcceptance $commitment): string
    {
        $commitment->loadMissing(['quote.contractor:id,business_name', 'version']);

        return __(':package already has a commitment: :contractor, version :version, :currency :amount. Confirm replacing it to accept this version.', [
            'package' => $package?->name,
            'contractor' => $commitment->quote->contractor->business_name,
            'version' => $commitment->version->version,
            'currency' => $commitment->version->currency->value,
            'amount' => $commitment->version->amount(),
        ]);
    }
}
