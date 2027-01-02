<?php

namespace App\Http\Requests\Admin;

use App\Enums\AccountType;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserUpdateRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)->ignore($user->id)],
            'role' => ['required', Rule::enum(Role::class)],
            'office_id' => ['nullable', 'integer', 'exists:offices,id'],
            // The one money account they may see. It must be real money, in the office chosen above.
            'own_account_id' => ['nullable', 'integer', Rule::exists('accounts', 'id')
                ->whereNot('type', AccountType::Historical->value)
                ->where(fn ($query) => $query->when($this->integer('office_id') ?: null, fn ($query, $officeId) => $query->where('office_id', $officeId)))],
            'active' => ['required', 'boolean'],
            // vault.use for someone other than the owner (08.3). Losing it sends the
            // vault auditors the list of secrets this person saw (VLT-14).
            'vault_access' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['own_account_id.exists' => __('Choose an account of the selected office.')];
    }
}
