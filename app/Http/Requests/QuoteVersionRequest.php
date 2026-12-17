<?php

namespace App\Http\Requests;

use App\Concerns\QuoteEstimateValidationRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Validates a revised estimate. base_version is the version number the revision
 * was based on, so a revision made from a stale page is refused.
 *
 * @phpstan-import-type EstimateAttributes from QuoteEstimateValidationRules
 * @phpstan-import-type EstimateItemAttributes from QuoteEstimateValidationRules
 */
class QuoteVersionRequest extends FormRequest
{
    use QuoteEstimateValidationRules;

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'base_version' => ['required', 'integer', 'min:1'],
            ...$this->estimateRules(),
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [
            fn (Validator $validator) => $this->requireDateOrder($validator, 'received_on', 'expires_on', __('received date'), __('expiration date')),
            fn (Validator $validator) => $this->requireCalculableLineAmounts($validator),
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
        return $this->estimateAttributeNames();
    }

    public function baseVersion(): int
    {
        return (int) $this->validated('base_version');
    }

    /** @return EstimateAttributes */
    public function estimateAttributes(): array
    {
        return $this->estimateAttributesFrom($this->validated());
    }

    /** @return list<EstimateItemAttributes> */
    public function estimateItems(): array
    {
        return $this->estimateItemsFrom($this->validated());
    }
}
