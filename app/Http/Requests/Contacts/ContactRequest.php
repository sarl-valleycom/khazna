<?php

namespace App\Http\Requests\Contacts;

use App\Enums\Language;
use App\Rules\ValidAlgerianPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'job_title' => ['nullable', 'string', 'max:255'],
            'is_primary' => ['sometimes', 'boolean'],
            'is_billing' => ['sometimes', 'boolean'],
            'is_technical' => ['sometimes', 'boolean'],
            'is_decision_maker' => ['sometimes', 'boolean'],
            'phone' => ['nullable', 'string', new ValidAlgerianPhone],
            'phone_is_whatsapp' => ['sometimes', 'boolean'],
            'email' => ['nullable', 'email', 'max:255'],
            'preferred_language' => ['nullable', Rule::enum(Language::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
