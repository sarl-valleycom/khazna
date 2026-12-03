<?php

namespace App\Http\Requests\Admin;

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
            'active' => ['sometimes', 'boolean'],
            // vault.use for someone other than the owner (08.3).
            'vault_access' => ['sometimes', 'boolean'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
        ];
    }
}
