<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Validates moving a comparison criterion to a 1-based position in its project's order. */
class ComparisonCriterionPositionRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'position' => ['required', 'integer', 'min:1'],
        ];
    }

    public function position(): int
    {
        return (int) $this->validated('position');
    }
}
