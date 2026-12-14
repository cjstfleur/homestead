<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ContractorRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'business_name' => ['required', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'website' => ['nullable', 'string', 'url:http,https', 'max:2048'],
            'trade' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:10000'],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'license_details' => ['nullable', 'string', 'max:2000'],
            'license_verified_on' => ['bail', 'nullable', 'string', 'date_format:Y-m-d', 'date'],
            'insurance_details' => ['nullable', 'string', 'max:2000'],
            'insurance_verified_on' => ['bail', 'nullable', 'string', 'date_format:Y-m-d', 'date'],
        ];
    }
}
