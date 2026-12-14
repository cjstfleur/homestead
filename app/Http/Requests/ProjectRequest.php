<?php

namespace App\Http\Requests;

use App\Enums\Currency;
use App\Enums\ProjectPriority;
use App\Models\Project;
use App\Models\Property;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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
            'priority' => ['required', 'string', Rule::enum(ProjectPriority::class)],
            'currency' => ['required', 'string', Rule::enum(Currency::class)],
            'budget' => ['nullable', 'string', "regex:/\\A[0-9]{1,12}$fraction\\z/"],
            'target_start_date' => ['bail', 'nullable', 'string', 'date_format:Y-m-d', 'date'],
            'target_end_date' => ['bail', 'nullable', 'string', 'date_format:Y-m-d', 'date'],
            'notes' => ['nullable', 'string', 'max:20000'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['target_start_date', 'target_end_date'])) {
                    return;
                }

                $start = $this->input('target_start_date');
                $end = $this->input('target_end_date');

                if (is_string($start) && is_string($end) && $end < $start) {
                    $validator->errors()->add('target_end_date', __('validation.after_or_equal', [
                        'attribute' => __('target end date'),
                        'date' => __('target start date'),
                    ]));
                }
            },
        ];
    }

    /** @return array{'budget.regex': string} */
    public function messages(): array
    {
        return [
            'budget.regex' => __('Enter a non-negative budget with up to 12 whole digits and the selected currency’s decimal precision.'),
        ];
    }

    /**
     * @return array{
     *     title: string, scope: ?string, room_id: ?int, priority: string,
     *     currency: Currency, budget_minor: ?int, target_start_date: ?string,
     *     target_end_date: ?string, notes: ?string
     * }
     */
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
