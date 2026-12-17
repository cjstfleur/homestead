<?php

namespace App\Http\Requests;

use App\Models\WorkPackage;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates accepting a quote version for a work package: an existing package
 * of the project (work_package_id) or a new one (work_package_name).
 * replaces_acceptance_id names the commitment the homeowner confirmed
 * replacing, so an overlap is never replaced without confirmation.
 */
class QuoteAcceptanceRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'work_package_id' => ['nullable', 'integer', 'min:1'],
            'work_package_name' => ['nullable', 'required_without:work_package_id', 'string', 'max:'.WorkPackage::NAME_MAX_LENGTH],
            'replaces_acceptance_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'work_package_name.required_without' => __('Choose a work package or name a new one.'),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'work_package_id' => __('work package'),
            'work_package_name' => __('work package name'),
        ];
    }

    /** The chosen existing package, or null when naming a new one. */
    public function workPackageId(): ?int
    {
        $id = $this->validated('work_package_id');

        return $id === null ? null : (int) $id;
    }

    public function workPackageName(): string
    {
        return (string) $this->validated('work_package_name');
    }

    /** The current commitment the homeowner confirmed replacing, if any. */
    public function replacesAcceptanceId(): ?int
    {
        $id = $this->validated('replaces_acceptance_id');

        return $id === null ? null : (int) $id;
    }
}
