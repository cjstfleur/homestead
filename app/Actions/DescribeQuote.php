<?php

namespace App\Actions;

use App\Models\Property;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\QuoteVersion;

/**
 * Describes one quote for its detail page and forms: the current summary, the
 * full estimate of the selected version (the current one by default) and the
 * history of every recorded version, newest first.
 *
 * An itemized estimate also compares the sum of its line amounts with the stated
 * total. The stated total stays authoritative; a difference is only reported.
 *
 * @phpstan-type QuoteEstimateItem array{
 *     id: int, description: ?string, quantity: ?string, unit_cost: ?string, amount: ?string, amount_calculated: bool
 * }
 * @phpstan-type QuoteItemTotals array{
 *     sum: ?string, difference: ?string, sum_exceeds_total: bool, lines_without_amount: int
 * }
 * @phpstan-type QuoteCoverage array{cost: string, label: string, value: string, value_label: string}
 * @phpstan-type QuoteEstimate array{
 *     id: int, version: int, current: bool, amount: string, currency: string, received_on: string,
 *     expires_on: ?string, estimated_duration: ?string, estimated_start_on: ?string, deposit_terms: ?string,
 *     payment_terms: ?string, warranty: ?string, scope: ?string, exclusions: ?string,
 *     coverage: list<QuoteCoverage>, recorded_at: ?string,
 *     items: list<QuoteEstimateItem>, item_totals: ?QuoteItemTotals
 * }
 * @phpstan-type QuoteVersionSummary array{
 *     id: int, version: int, current: bool, amount: string, currency: string,
 *     received_on: string, expires_on: ?string, recorded_at: ?string
 * }
 * @phpstan-type QuoteDetail array{
 *     id: int, project_id: int, title: string, status: string, status_label: string,
 *     requested_on: ?string, amount: ?string, currency: ?string, version: ?int,
 *     received_on: ?string, expires_on: ?string, expiry: ?string,
 *     contractor: array{id: int, name: string, archived: bool},
 *     project: array{id: int, title: string, archived: bool},
 *     notes: ?string, estimate: ?QuoteEstimate, versions: list<QuoteVersionSummary>
 * }
 */
class DescribeQuote
{
    /**
     * @param  QuoteVersion|null  $selected  A version of this quote; null selects the current version.
     * @return QuoteDetail
     */
    public function __invoke(Property $property, Quote $quote, ?QuoteVersion $selected = null): array
    {
        $quote->load(['contractor:id,business_name,archived_at', 'project:id,title,archived_at', 'currentVersion']);
        $version = $selected ?? $quote->currentVersion;
        $history = $quote->versions()->orderByDesc('version')
            ->get(['id', 'quote_id', 'version', 'amount_minor', 'currency', 'received_on', 'expires_on', 'created_at']);

        return [
            ...ListQuotes::summary($quote, now($property->timezone)->toDateString()),
            'notes' => $quote->notes,
            'estimate' => $version === null ? null : [
                'id' => $version->id,
                'version' => $version->version,
                'current' => $version->id === $quote->current_version_id,
                'amount' => $version->amount(),
                'currency' => $version->currency->value,
                'received_on' => $version->received_on,
                'expires_on' => $version->expires_on,
                'estimated_duration' => $version->estimated_duration,
                'estimated_start_on' => $version->estimated_start_on,
                'deposit_terms' => $version->deposit_terms,
                'payment_terms' => $version->payment_terms,
                'warranty' => $version->warranty,
                'scope' => $version->scope,
                'exclusions' => $version->exclusions,
                'coverage' => self::coverage($version),
                'recorded_at' => $version->created_at?->toIso8601String(),
                'items' => $this->items($version),
                'item_totals' => $this->itemTotals($version),
            ],
            'versions' => array_values($history->map(fn (QuoteVersion $entry): array => [
                'id' => $entry->id,
                'version' => $entry->version,
                'current' => $entry->id === $quote->current_version_id,
                'amount' => $entry->amount(),
                'currency' => $entry->currency->value,
                'received_on' => $entry->received_on,
                'expires_on' => $entry->expires_on,
                'recorded_at' => $entry->created_at?->toIso8601String(),
            ])->all()),
        ];
    }

    /**
     * Whether the version covers each standard cost. Unknown stays labeled Unknown.
     *
     * @return list<QuoteCoverage>
     */
    public static function coverage(QuoteVersion $version): array
    {
        $coverage = [];

        foreach ($version->coverage() as $cost => $value) {
            $coverage[] = [
                'cost' => $cost,
                'label' => QuoteVersion::coverageLabel($cost),
                'value' => $value->value,
                'value_label' => $value->label(),
            ];
        }

        return $coverage;
    }

    /** @return list<QuoteEstimateItem> */
    private function items(QuoteVersion $version): array
    {
        $currency = $version->currency;

        return array_values($version->items->map(fn (QuoteItem $item): array => [
            'id' => $item->id,
            'description' => $item->description,
            'quantity' => $item->quantity_thousandths === null ? null : QuoteItem::formatQuantity($item->quantity_thousandths),
            'unit_cost' => $item->unit_cost_minor === null ? null : $currency->formatMinorUnits($item->unit_cost_minor),
            'amount' => $item->amount_minor === null ? null : $currency->formatMinorUnits($item->amount_minor),
            'amount_calculated' => $item->amount_calculated,
        ])->all());
    }

    /**
     * Compare the line amounts with the stated total. Lines without an amount are
     * counted but not summed; with no line amounts there is nothing to compare.
     *
     * @return QuoteItemTotals|null
     */
    private function itemTotals(QuoteVersion $version): ?array
    {
        if ($version->items->isEmpty()) {
            return null;
        }

        $amounts = $version->items->pluck('amount_minor')->filter(fn (?int $amount): bool => $amount !== null);
        $sum = (int) $amounts->sum();
        $compared = $amounts->isNotEmpty() && $sum !== $version->amount_minor;

        return [
            'sum' => $amounts->isEmpty() ? null : $version->currency->formatMinorUnits($sum),
            'difference' => $compared ? $version->currency->formatMinorUnits(abs($sum - $version->amount_minor)) : null,
            'sum_exceeds_total' => $compared && $sum > $version->amount_minor,
            'lines_without_amount' => $version->items->count() - $amounts->count(),
        ];
    }
}
