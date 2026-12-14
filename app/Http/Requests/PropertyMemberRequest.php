<?php

namespace App\Http\Requests;

use App\Enums\PropertyRole;
use App\Models\Property;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PropertyMemberRequest extends FormRequest
{
    /**
     * The account matching the email input, once looked up.
     */
    private ?User $account = null;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', 'string', Rule::enum(PropertyRole::class)],
        ];
    }

    /**
     * Get the "after" validation callables for the request.
     *
     * The email must match an existing account exactly, so owners cannot
     * browse or search the accounts of the instance.
     *
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $account = $this->account();

                if ($account === null) {
                    $validator->errors()->add('email', __('No account uses this email address. The person needs an account before you can add them.'));

                    return;
                }

                /** @var Property $property */
                $property = $this->route('property');

                if ($property->users()->whereKey($account->id)->exists()) {
                    $validator->errors()->add('email', __('This person is already a member of the property.'));
                }
            },
        ];
    }

    /**
     * Get the account whose email address matches the input, ignoring case.
     */
    public function account(): ?User
    {
        return $this->account ??= User::query()
            ->whereRaw('lower(email) = ?', [Str::lower((string) $this->input('email'))])
            ->first();
    }

    /**
     * Get the role to grant.
     */
    public function role(): PropertyRole
    {
        return $this->enum('role', PropertyRole::class);
    }
}
