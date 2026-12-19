<?php

namespace App\Actions;

use App\Models\ComparisonCriterion;
use App\Models\ComparisonValue;
use App\Models\Project;
use App\Models\Property;
use App\Models\Quote;
use App\Models\QuoteVersion;
use Illuminate\Support\Facades\Validator;

/**
 * Compares two or more priced quote versions of one project side by side.
 *
 * Any recorded version is eligible, current or historical, as long as it belongs
 * to a quote of this project and every selected version uses the same currency.
 * Unpriced quotes have no versions, so they cannot be selected. A selection that
 * fails any check returns an error and no comparison data.
 *
 * The lowest quoted price is marked on every column that has it, so tied prices
 * are all marked. Nothing is ranked or recommended.
 *
 * The project's own criteria follow the standard rows, in their configured
 * order. Their answers are comparison annotations per version, kept apart from
 * the version's terms; an unanswered criterion reads Unknown.
 *
 * @phpstan-import-type QuoteCoverage from DescribeQuote
 *
 * @phpstan-type ComparisonOptionVersion array{
 *     id: int, version: int, current: bool, amount: string, currency: string, received_on: string
 * }
 * @phpstan-type ComparisonCriterionSummary array{id: int, label: string, type: string, type_label: string}
 * @phpstan-type ComparisonAnswer array{criterion_id: int, value: ?string, label: string}
 * @phpstan-type ComparisonOption array{
 *     quote: array{id: int, title: string, status_label: string, contractor: string},
 *     versions: list<ComparisonOptionVersion>
 * }
 * @phpstan-type ComparisonColumn array{
 *     id: int, version: int, current: bool, lowest: bool, amount: string, currency: string,
 *     quote: array{id: int, title: string, status_label: string, notes: ?string},
 *     contractor: string, received_on: string, expires_on: ?string,
 *     estimated_duration: ?string, estimated_start_on: ?string, deposit_terms: ?string,
 *     payment_terms: ?string, warranty: ?string, scope: ?string, exclusions: ?string,
 *     coverage: list<QuoteCoverage>, criteria: list<ComparisonAnswer>
 * }
 * @phpstan-type Comparison array{
 *     options: list<ComparisonOption>, criteria: list<ComparisonCriterionSummary>, selected: list<int>, error: ?string,
 *     comparison: array{currency: string, columns: list<ComparisonColumn>}|null
 * }
 */
class CompareQuoteVersions
{
    /**
     * @param  mixed  $selection  The requested version ids; null when nothing was requested.
     * @return Comparison
     */
    public function __invoke(Property $property, Project $project, mixed $selection): array
    {
        $quotes = $project->quotes()
            ->where('property_id', $property->id)
            ->whereNotNull('current_version_id')
            ->with(['contractor:id,business_name', 'versions' => fn ($query) => $query->orderByDesc('version')])
            ->orderBy('title')->orderBy('id')
            ->get();

        /** @var array<int, QuoteVersion> $eligible */
        $eligible = [];

        foreach ($quotes as $quote) {
            foreach ($quote->versions as $version) {
                $version->setRelation('quote', $quote);
                $eligible[$version->id] = $version;
            }
        }

        $criteria = $project->comparisonCriteria()->orderBy('position')->orderBy('id')->get();

        $result = [
            'options' => array_values($quotes->map(fn (Quote $quote): array => [
                'quote' => [
                    'id' => $quote->id,
                    'title' => $quote->title,
                    'status_label' => $quote->status->label(),
                    'contractor' => $quote->contractor->business_name,
                ],
                'versions' => array_values($quote->versions->map(fn (QuoteVersion $version): array => [
                    'id' => $version->id,
                    'version' => $version->version,
                    'current' => $version->id === $quote->current_version_id,
                    'amount' => $version->amount(),
                    'currency' => $version->currency->value,
                    'received_on' => $version->received_on,
                ])->all()),
            ])->all()),
            'criteria' => array_values($criteria->map(fn (ComparisonCriterion $criterion): array => [
                'id' => $criterion->id,
                'label' => $criterion->label,
                'type' => $criterion->type->value,
                'type_label' => $criterion->type->label(),
            ])->all()),
            'selected' => [],
            'error' => null,
            'comparison' => null,
        ];

        if ($selection === null) {
            return $result;
        }

        $validator = Validator::make(['versions' => $selection], [
            'versions' => ['bail', 'array', 'list', 'min:2'],
            'versions.*' => ['integer', 'min:1'],
        ], [
            'versions.array' => __('Select at least two versions to compare.'),
            'versions.list' => __('Select at least two versions to compare.'),
            'versions.min' => __('Select at least two versions to compare.'),
            'versions.*' => __('Select versions of this project’s priced quotes.'),
        ]);

        if ($validator->fails()) {
            return [...$result, 'error' => $validator->errors()->first()];
        }

        /** @var list<int|string> $selection */
        $ids = array_values(array_unique(array_map(intval(...), $selection)));
        $known = array_values(array_filter($ids, fn (int $id): bool => isset($eligible[$id])));
        $result['selected'] = $known;

        if (count($ids) < 2) {
            return [...$result, 'error' => __('Select at least two different versions to compare.')];
        }

        if (count($known) !== count($ids)) {
            return [...$result, 'error' => __('Select versions of this project’s priced quotes. Quote requests without a price cannot be compared.')];
        }

        /** @var list<QuoteVersion> $versions */
        $versions = array_values(array_filter($eligible, fn (QuoteVersion $version): bool => in_array($version->id, $ids, true)));
        $currencies = array_unique(array_map(fn (QuoteVersion $version): string => $version->currency->value, $versions));

        if (count($currencies) > 1) {
            return [...$result, 'error' => __('Select versions in one currency. Versions in :currencies cannot be compared without conversion.', ['currencies' => implode(', ', $currencies)])];
        }

        $lowest = min($versions[0]->amount_minor, ...array_map(fn (QuoteVersion $version): int => $version->amount_minor, $versions));

        /** @var array<int, array<int, string>> $answers Values by version id, then criterion id. */
        $answers = [];

        foreach (ComparisonValue::query()->where('project_id', $project->id)->whereIn('quote_version_id', $ids)->get() as $answer) {
            $answers[$answer->quote_version_id][$answer->comparison_criterion_id] = $answer->value;
        }

        return [...$result, 'comparison' => [
            'currency' => $versions[0]->currency->value,
            'columns' => array_map(fn (QuoteVersion $version): array => $this->column($version, $lowest, array_values(array_map(
                fn (ComparisonCriterion $criterion): array => [
                    'criterion_id' => $criterion->id,
                    'value' => $answers[$version->id][$criterion->id] ?? null,
                    'label' => $criterion->display($answers[$version->id][$criterion->id] ?? null),
                ],
                $criteria->all(),
            ))), $versions),
        ]];
    }

    /**
     * @param  list<ComparisonAnswer>  $criteria
     * @return ComparisonColumn
     */
    private function column(QuoteVersion $version, int $lowest, array $criteria): array
    {
        $quote = $version->quote;

        return [
            'id' => $version->id,
            'version' => $version->version,
            'current' => $version->id === $quote->current_version_id,
            'lowest' => $version->amount_minor === $lowest,
            'amount' => $version->amount(),
            'currency' => $version->currency->value,
            'quote' => [
                'id' => $quote->id,
                'title' => $quote->title,
                'status_label' => $quote->status->label(),
                'notes' => $quote->notes,
            ],
            'contractor' => $quote->contractor->business_name,
            'received_on' => $version->received_on,
            'expires_on' => $version->expires_on,
            'estimated_duration' => $version->estimated_duration,
            'estimated_start_on' => $version->estimated_start_on,
            'deposit_terms' => $version->deposit_terms,
            'payment_terms' => $version->payment_terms,
            'warranty' => $version->warranty,
            'scope' => $version->scope,
            'exclusions' => $version->exclusions,
            'coverage' => DescribeQuote::coverage($version),
            'criteria' => $criteria,
        ];
    }
}
