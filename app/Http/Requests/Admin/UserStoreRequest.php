<?php

namespace App\Http\Requests\Admin;

use App\Enums\AccountType;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserStoreRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)],
            'role' => ['required', Rule::enum(Role::class)],
            'office_id' => ['nullable', 'integer', 'exists:offices,id'],
            // The one money account they may see. It must be real money, in the office chosen above.
            'own_account_id' => ['nullable', 'integer', Rule::exists('accounts', 'id')
                ->whereNot('type', AccountType::Historical->value)
                ->where(fn ($query) => $query->when($this->integer('office_id') ?: null, fn ($query, $officeId) => $query->where('office_id', $officeId)))],
            'active' => ['sometimes', 'boolean'],
            // vault.use for someone other than the owner (08.3).
            'vault_access' => ['sometimes', 'boolean'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['own_account_id.exists' => __('Choose an account of the selected office.')];
    }
}
