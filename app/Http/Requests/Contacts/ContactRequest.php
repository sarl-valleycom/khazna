<?php

namespace App\Http\Requests\Contacts;

use App\Enums\Language;
use App\Models\Contact;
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
     * A number saved before the phone check existed is sent back as it is by the edit form:
     * unchanged, it is left out instead of refused, so the other fields can still be saved.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $contact = $this->route('contact');
        $stored = $contact instanceof Contact ? $contact->phone : null;
        $sent = $this->input('phone');
        $unchanged = is_string($stored) && $stored !== '' && is_string($sent) && trim($sent) === $stored;

        return [
            'name' => ['required', 'string', 'max:255'],
            'job_title' => ['nullable', 'string', 'max:255'],
            'is_primary' => ['sometimes', 'boolean'],
            'is_billing' => ['sometimes', 'boolean'],
            'is_technical' => ['sometimes', 'boolean'],
            'is_decision_maker' => ['sometimes', 'boolean'],
            'phone' => $unchanged ? ['exclude'] : ['nullable', 'string', new ValidAlgerianPhone],
            'phone_is_whatsapp' => ['sometimes', 'boolean'],
            'email' => ['nullable', 'email', 'max:255'],
            'preferred_language' => ['nullable', Rule::enum(Language::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
