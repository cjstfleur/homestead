<?php

namespace App\Http\Requests;

use App\Concerns\QuoteEstimateValidationRules;
use App\Enums\QuoteStatus;
use App\Models\Property;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validates a quote request and, when a price is received, its first priced estimate.
 *
 * @phpstan-import-type EstimateAttributes from QuoteEstimateValidationRules
 * @phpstan-import-type EstimateItemAttributes from QuoteEstimateValidationRules
 */
class QuoteRequest extends FormRequest
{
    use QuoteEstimateValidationRules;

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
            'requested_on' => ['bail', 'nullable', 'string', 'date_format:Y-m-d', 'date'],
            'notes' => ['nullable', 'string', 'max:20000'],
            'price_received' => ['sometimes', 'boolean'],
        ];

        return $this->recordsEstimate() ? [...$rules, ...$this->estimateRules()] : $rules;
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->recordsEstimate()) {
                    return;
                }

                $this->requireDateOrder($validator, 'requested_on', 'received_on', __('request date'), __('received date'));
                $this->requireDateOrder($validator, 'received_on', 'expires_on', __('received date'), __('expiration date'));
                $this->requireCalculableLineAmounts($validator);
            },
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return $this->estimateMessages();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'contractor_id' => __('contractor'),
            'requested_on' => __('request date'),
            ...$this->estimateAttributeNames(),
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
        return $this->recordsEstimate() ? $this->estimateAttributesFrom($this->validated()) : null;
    }

    /** @return list<EstimateItemAttributes> */
    public function estimateItems(): array
    {
        return $this->recordsEstimate() ? $this->estimateItemsFrom($this->validated()) : [];
    }
}
