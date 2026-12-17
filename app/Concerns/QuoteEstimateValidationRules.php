<?php

namespace App\Concerns;

use App\Enums\Currency;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validation shared by every priced quote version: the first estimate and each revision.
 *
 * @phpstan-type EstimateAttributes array{
 *     amount_minor: int, currency: Currency, received_on: string, expires_on: ?string,
 *     estimated_duration: ?string, estimated_start_on: ?string, deposit_terms: ?string,
 *     payment_terms: ?string, warranty: ?string, scope: ?string, exclusions: ?string
 * }
 */
trait QuoteEstimateValidationRules
{
    private const string ESTIMATE_DATE = 'date_format:Y-m-d';

    /**
     * Get the validation rules for a priced estimate.
     *
     * @return array<string, list<mixed>>
     */
    protected function estimateRules(): array
    {
        $currency = $this->input('currency');
        $currency = is_string($currency) ? Currency::tryFrom($currency) : null;

        return [
            'amount' => ['required', 'string', 'regex:'.($currency ?? Currency::Usd)->amountPattern()],
            'currency' => ['required', 'string', Rule::enum(Currency::class)],
            'received_on' => ['bail', 'required', 'string', self::ESTIMATE_DATE, 'date'],
            'expires_on' => ['bail', 'nullable', 'string', self::ESTIMATE_DATE, 'date'],
            'estimated_duration' => ['nullable', 'string', 'max:255'],
            'estimated_start_on' => ['bail', 'nullable', 'string', self::ESTIMATE_DATE, 'date'],
            'deposit_terms' => ['nullable', 'string', 'max:2000'],
            'payment_terms' => ['nullable', 'string', 'max:2000'],
            'warranty' => ['nullable', 'string', 'max:2000'],
            'scope' => ['nullable', 'string', 'max:20000'],
            'exclusions' => ['nullable', 'string', 'max:20000'],
        ];
    }

    /** @return array<string, string> */
    protected function estimateMessages(): array
    {
        return [
            'amount.required' => __('Enter the quoted amount. Use 0 for a free quote.'),
            'amount.regex' => __('Enter a non-negative amount with up to 12 whole digits and the selected currency’s decimal precision.'),
        ];
    }

    /** @return array<string, string> */
    protected function estimateAttributeNames(): array
    {
        return [
            'received_on' => __('received date'),
            'expires_on' => __('expiration date'),
            'estimated_start_on' => __('estimated start date'),
        ];
    }

    /**
     * Build version attributes from validated input, in integer minor units.
     *
     * @param  array<string, mixed>  $values
     * @return EstimateAttributes
     */
    protected function estimateAttributesFrom(array $values): array
    {
        $currency = Currency::from($values['currency']);

        return [
            'amount_minor' => $currency->toMinorUnits($values['amount']),
            'currency' => $currency,
            'received_on' => $values['received_on'],
            'expires_on' => $values['expires_on'] ?? null,
            'estimated_duration' => $values['estimated_duration'] ?? null,
            'estimated_start_on' => $values['estimated_start_on'] ?? null,
            'deposit_terms' => $values['deposit_terms'] ?? null,
            'payment_terms' => $values['payment_terms'] ?? null,
            'warranty' => $values['warranty'] ?? null,
            'scope' => $values['scope'] ?? null,
            'exclusions' => $values['exclusions'] ?? null,
        ];
    }

    /** Add an error when the later date input precedes the earlier one. */
    protected function requireDateOrder(Validator $validator, string $earlier, string $later, string $earlierLabel, string $laterLabel): void
    {
        if ($validator->errors()->hasAny([$earlier, $later])) {
            return;
        }

        $start = $this->input($earlier);
        $end = $this->input($later);

        if (is_string($start) && is_string($end) && $end < $start) {
            $validator->errors()->add($later, __('validation.after_or_equal', ['attribute' => $laterLabel, 'date' => $earlierLabel]));
        }
    }
}
