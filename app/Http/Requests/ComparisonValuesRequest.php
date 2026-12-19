<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the answers recorded for one quote version, one entry per criterion.
 * Whether each criterion belongs to the project and accepts its value is
 * checked against the project's criteria when the answers are saved.
 */
class ComparisonValuesRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'values' => ['required', 'array', 'list'],
            'values.*' => ['array:criterion_id,value'],
            'values.*.criterion_id' => ['required', 'integer', 'min:1', 'distinct'],
            'values.*.value' => ['nullable', 'string'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'values.required' => __('Record at least one answer.'),
            'values.*.criterion_id.distinct' => __('Each criterion can be answered once.'),
            'values.*.criterion_id.*' => __('Choose criteria of this project.'),
        ];
    }

    /** @return list<array{criterion_id: int, value: ?string}> */
    public function answers(): array
    {
        /** @var list<array{criterion_id: int|string, value?: ?string}> $values */
        $values = $this->validated('values');

        return array_map(fn (array $entry): array => [
            'criterion_id' => (int) $entry['criterion_id'],
            'value' => $entry['value'] ?? null,
        ], $values);
    }
}
