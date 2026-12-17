<?php

namespace App\Actions;

use App\Enums\Currency;
use App\Models\Project;
use App\Models\Property;
use App\Models\Quote;
use App\Models\QuoteAcceptance;
use App\Models\WorkPackage;
use Illuminate\Support\Collection;

/**
 * Describes a project's work packages, their current commitments and every
 * recorded acceptance. Commitment totals count, per currency, only the quoted
 * amount of each package's currently accepted version, so replaced acceptances
 * and superseded versions are never counted twice.
 *
 * @phpstan-type CommitmentQuote array{id: int, title: string, contractor: string}
 * @phpstan-type CommitmentVersion array{id: int, version: int, amount: string, currency: string}
 * @phpstan-type Commitment array{acceptance_id: int, accepted_at: string, quote: CommitmentQuote, version: CommitmentVersion}
 * @phpstan-type WorkPackageSummary array{id: int, name: string, commitment: ?Commitment}
 * @phpstan-type AcceptanceEntry array{
 *     id: int, accepted_at: string, current: bool, replaced_at: ?string,
 *     work_package: array{id: int, name: string}, quote: CommitmentQuote, version: CommitmentVersion
 * }
 * @phpstan-type CommitmentTotal array{currency: string, amount: string, packages: int}
 * @phpstan-type ProjectCommitments array{
 *     totals: list<CommitmentTotal>, packages: list<WorkPackageSummary>, acceptances: list<AcceptanceEntry>
 * }
 * @phpstan-type QuoteAcceptances array{
 *     packages: list<WorkPackageSummary>, acceptances: list<AcceptanceEntry>, expired: bool
 * }
 */
class DescribeCommitments
{
    /** @return ProjectCommitments */
    public function __invoke(Project $project): array
    {
        $acceptances = $this->acceptances($project);
        $packages = $this->packages($project, $acceptances);

        return [
            'totals' => $this->totals($packages),
            'packages' => $packages,
            'acceptances' => array_reverse($acceptances),
        ];
    }

    /**
     * The quote page's view: every package of the project, so the homeowner can
     * choose one and see an overlapping commitment before confirming, and this
     * quote's own acceptances, newest first.
     *
     * @return QuoteAcceptances
     */
    public function forQuote(Property $property, Project $project, Quote $quote): array
    {
        $acceptances = $this->acceptances($project);
        $expiresOn = $quote->currentVersion?->expires_on;

        return [
            'packages' => $this->packages($project, $acceptances),
            'acceptances' => array_values(array_filter(
                array_reverse($acceptances),
                fn (array $entry): bool => $entry['quote']['id'] === $quote->id,
            )),
            'expired' => $expiresOn !== null && $expiresOn < now($property->timezone)->toDateString(),
        ];
    }

    /**
     * Every acceptance in the project, oldest first, with the time a later
     * acceptance for the same package replaced it.
     *
     * @return list<AcceptanceEntry>
     */
    private function acceptances(Project $project): array
    {
        $records = $project->quoteAcceptances()
            ->with([
                'workPackage:id,name,current_acceptance_id',
                'quote:id,title,contractor_id',
                'quote.contractor:id,business_name',
                'version:id,quote_id,version,amount_minor,currency',
            ])
            ->orderBy('accepted_at')->orderBy('id')
            ->get();
        $replacedAt = [];

        foreach ($records->groupBy('work_package_id') as $history) {
            $history = $history->values();

            foreach ($history as $index => $acceptance) {
                $next = $history->get($index + 1);
                $replacedAt[$acceptance->id] = $next?->accepted_at->toIso8601String();
            }
        }

        return array_values($records->map(fn (QuoteAcceptance $acceptance): array => [
            'id' => $acceptance->id,
            'accepted_at' => $acceptance->accepted_at->toIso8601String(),
            'current' => $acceptance->workPackage->current_acceptance_id === $acceptance->id,
            'replaced_at' => $replacedAt[$acceptance->id] ?? null,
            'work_package' => ['id' => $acceptance->workPackage->id, 'name' => $acceptance->workPackage->name],
            'quote' => [
                'id' => $acceptance->quote->id,
                'title' => $acceptance->quote->title,
                'contractor' => $acceptance->quote->contractor->business_name,
            ],
            'version' => [
                'id' => $acceptance->version->id,
                'version' => $acceptance->version->version,
                'amount' => $acceptance->version->amount(),
                'currency' => $acceptance->version->currency->value,
            ],
        ])->all());
    }

    /**
     * @param  list<AcceptanceEntry>  $acceptances
     * @return list<WorkPackageSummary>
     */
    private function packages(Project $project, array $acceptances): array
    {
        $byId = array_column($acceptances, null, 'id');

        return array_values($project->workPackages()->orderByRaw('lower(name)')->orderBy('id')
            ->get(['id', 'name', 'current_acceptance_id'])
            ->map(function (WorkPackage $package) use ($byId): array {
                $current = $package->current_acceptance_id === null ? null : $byId[$package->current_acceptance_id] ?? null;

                return [
                    'id' => $package->id,
                    'name' => $package->name,
                    'commitment' => $current === null ? null : [
                        'acceptance_id' => $current['id'],
                        'accepted_at' => $current['accepted_at'],
                        'quote' => $current['quote'],
                        'version' => $current['version'],
                    ],
                ];
            })->all());
    }

    /**
     * Sum each package's current commitment per currency, in integer minor units.
     *
     * @param  list<WorkPackageSummary>  $packages
     * @return list<CommitmentTotal>
     */
    private function totals(array $packages): array
    {
        /** @var Collection<int, CommitmentVersion> $committed */
        $committed = collect($packages)->pluck('commitment.version')->filter()->values();

        return array_values($committed->groupBy('currency')->sortKeys()
            ->map(function (Collection $versions, string $code): array {
                $currency = Currency::from($code);
                $sum = $versions->sum(fn (array $version): int => $currency->toMinorUnits($version['amount']));

                return ['currency' => $code, 'amount' => $currency->formatMinorUnits($sum), 'packages' => $versions->count()];
            })->all());
    }
}
