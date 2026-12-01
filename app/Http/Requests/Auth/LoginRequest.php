<?php

namespace App\Http\Requests\Auth;

use Illuminate\Contracts\Validation\ValidationRule;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Requests\LoginRequest as FortifyLoginRequest;

/**
 * Fortify's login request, taking either the 4-digit login code on its own or
 * the email and password. Bound in place of Fortify's own, so both keep
 * Fortify's two-factor step and session handling.
 */
class LoginRequest extends FortifyLoginRequest
{
    protected function prepareForValidation(): void
    {
        // Fortify lowercases the email and keys its limiter on it, so a code
        // login without one gets an empty email rather than none.
        if ($this->filled('code') && ! $this->filled(Fortify::username())) {
            $this->merge([Fortify::username() => '']);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            Fortify::username() => ['required_without:code', 'nullable', 'string'],
            'password' => ['required_without:code', 'nullable', 'string'],
            'code' => ['nullable', 'string', 'max:20'],
            'remember' => ['sometimes'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            Fortify::username().'.required_without' => __('Enter your email.'),
            'password.required_without' => __('Enter your password.'),
        ];
    }
}
