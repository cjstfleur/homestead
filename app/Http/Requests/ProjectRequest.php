<?php

namespace App\Http\Requests;

use App\Enums\Currency;
use App\Enums\ProjectPriority;
use App\Models\Project;
use App\Models\Property;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProjectRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        /** @var Property $property */
        $property = $this->route('property');
        /** @var Project|null $project */
        $project = $this->route('project');

        $this->mergeIfMissing(['currency' => ($project->currency ?? $property->currency)->value]);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $currency = $this->input('currency');
        $digits = is_string($currency) ? Currency::tryFrom($currency)?->minorUnitDigits() : null;
        $fraction = $digits ? "(?:\\.[0-9]{1,$digits})?" : '';

        return [
            'title' => ['required', 'string', 'max:255'],
            'scope' => ['nullable', 'string', 'max:20000'],
            'room_id' => ['nullable', 'integer', 'min:1'],
            'priority' => ['required', Rule::enum(ProjectPriority::class)],
            'currency' => ['required', Rule::enum(Currency::class)],
            'budget' => ['nullable', 'string', "regex:/\\A[0-9]{1,12}$fraction\\z/"],
            'target_start_date' => ['nullable', 'date', 'date_format:Y-m-d'],
            'target_end_date' => ['nullable', 'date', 'date_format:Y-m-d', 'after_or_equal:target_start_date'],
            'notes' => ['nullable', 'string', 'max:20000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'budget.regex' => __('Enter a non-negative budget with up to 12 whole digits and the selected currency’s decimal precision.'),
        ];
    }

    /** @return array<string, mixed> */
    public function projectAttributes(): array
    {
        $values = $this->validated();
        $currency = Currency::from($values['currency']);
        $budget = $values['budget'] ?? null;
        $minor = null;

        if ($budget !== null) {
            [$whole, $fraction] = array_pad(explode('.', $budget, 2), 2, '');
            $minor = (int) ($whole.str_pad($fraction, $currency->minorUnitDigits(), '0'));
        }

        return [
            'title' => $values['title'],
            'scope' => $values['scope'] ?? null,
            'room_id' => isset($values['room_id']) ? (int) $values['room_id'] : null,
            'priority' => $values['priority'],
            'currency' => $currency,
            'budget_minor' => $minor,
            'target_start_date' => $values['target_start_date'] ?? null,
            'target_end_date' => $values['target_end_date'] ?? null,
            'notes' => $values['notes'] ?? null,
        ];
    }
}
