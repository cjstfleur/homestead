<?php

namespace App\Http\Requests;

use App\Enums\ComparisonCriterionType;
use App\Models\ComparisonCriterion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validates the label and answer type of a project's comparison criterion. */
class ComparisonCriterionRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:'.ComparisonCriterion::LABEL_MAX_LENGTH],
            'type' => ['required', 'string', Rule::enum(ComparisonCriterionType::class)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'type.required' => __('Choose the type of answer.'),
            'type.enum' => __('Choose the type of answer.'),
        ];
    }

    public function label(): string
    {
        return (string) $this->validated('label');
    }

    public function type(): ComparisonCriterionType
    {
        return ComparisonCriterionType::from((string) $this->validated('type'));
    }
}
