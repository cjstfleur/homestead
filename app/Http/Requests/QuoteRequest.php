<?php

namespace App\Http\Requests;

use App\Enums\Currency;
use App\Enums\QuoteStatus;
use App\Models\Property;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validates a quote request and, when a price is received, its first priced estimate.
 *
 * @phpstan-type EstimateAttributes array{
 *     amount_minor: int, currency: Currency, received_on: string, expires_on: ?string,
 *     estimated_duration: ?string, estimated_start_on: ?string, deposit_terms: ?string,
 *     payment_terms: ?string, warranty: ?string, scope: ?string, exclusions: ?string
 * }
 */
class QuoteRequest extends FormRequest
{
    private const string DATE = 'date_format:Y-m-d';

    protected function prepareForValidation(): void
    {
        if ($this->recordsEstimate()) {
            /** @var Property $property */
            $property = $this->route('property');

            $this->mergeIfMissing(['currency' => $property->currency->value]);
        }
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $rules = [
            'title' => ['required', 'string', 'max:255'],
            'contractor_id' => ['required', 'integer', 'min:1'],
            'status' => ['required', 'string', Rule::enum(QuoteStatus::class)],
            'requested_on' => ['bail', 'nullable', 'string', self::DATE, 'date'],
            'notes' => ['nullable', 'string', 'max:20000'],
            'price_received' => ['sometimes', 'boolean'],
        ];

        if (! $this->recordsEstimate()) {
            return $rules;
        }

        $currency = $this->input('currency');
        $currency = is_string($currency) ? Currency::tryFrom($currency) : null;

        return [
            ...$rules,
            'amount' => ['required', 'string', 'regex:'.($currency ?? Currency::Usd)->amountPattern()],
            'currency' => ['required', 'string', Rule::enum(Currency::class)],
            'received_on' => ['bail', 'required', 'string', self::DATE, 'date'],
            'expires_on' => ['bail', 'nullable', 'string', self::DATE, 'date'],
            'estimated_duration' => ['nullable', 'string', 'max:255'],
            'estimated_start_on' => ['bail', 'nullable', 'string', self::DATE, 'date'],
            'deposit_terms' => ['nullable', 'string', 'max:2000'],
            'payment_terms' => ['nullable', 'string', 'max:2000'],
            'warranty' => ['nullable', 'string', 'max:2000'],
            'scope' => ['nullable', 'string', 'max:20000'],
            'exclusions' => ['nullable', 'string', 'max:20000'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->recordsEstimate()) {
                    return;
                }

                $this->requireOrder($validator, 'requested_on', 'received_on', __('request date'), __('received date'));
                $this->requireOrder($validator, 'received_on', 'expires_on', __('received date'), __('expiration date'));
            },
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'amount.required' => __('Enter the quoted amount. Use 0 for a free quote.'),
            'amount.regex' => __('Enter a non-negative amount with up to 12 whole digits and the selected currency’s decimal precision.'),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'contractor_id' => __('contractor'),
            'requested_on' => __('request date'),
            'received_on' => __('received date'),
            'expires_on' => __('expiration date'),
            'estimated_start_on' => __('estimated start date'),
        ];
    }

    /** Whether the request records the first priced estimate. */
    public function recordsEstimate(): bool
    {
        return $this->boolean('price_received');
    }

    /** @return array{contractor_id: int, title: string, status: QuoteStatus, requested_on: ?string, notes: ?string} */
    public function quoteAttributes(): array
    {
        $values = $this->validated();

        return [
            'contractor_id' => (int) $values['contractor_id'],
            'title' => $values['title'],
            'status' => QuoteStatus::from($values['status']),
            'requested_on' => $values['requested_on'] ?? null,
            'notes' => $values['notes'] ?? null,
        ];
    }

    /** @return EstimateAttributes|null */
    public function estimateAttributes(): ?array
    {
        if (! $this->recordsEstimate()) {
            return null;
        }

        $values = $this->validated();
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

    private function requireOrder(Validator $validator, string $earlier, string $later, string $earlierLabel, string $laterLabel): void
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
