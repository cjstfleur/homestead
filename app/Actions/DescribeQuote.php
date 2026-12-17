<?php

namespace App\Actions;

use App\Models\Property;
use App\Models\Quote;
use App\Models\QuoteVersion;

/**
 * Describes one quote for its detail page and forms: the current summary, the
 * full estimate of the selected version (the current one by default) and the
 * history of every recorded version, newest first.
 *
 * @phpstan-type QuoteEstimate array{
 *     id: int, version: int, current: bool, amount: string, currency: string, received_on: string,
 *     expires_on: ?string, estimated_duration: ?string, estimated_start_on: ?string, deposit_terms: ?string,
 *     payment_terms: ?string, warranty: ?string, scope: ?string, exclusions: ?string, recorded_at: ?string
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
                'recorded_at' => $version->created_at?->toIso8601String(),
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
}
