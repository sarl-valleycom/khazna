<?php

namespace App\Http\Requests\Notes;

use App\Enums\NoteKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class NoteRequest extends FormRequest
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
            'kind' => [$this->isMethod('post') ? 'required' : 'prohibited', Rule::enum(NoteKind::class)->except(NoteKind::Runbook)],
            'body' => ['required', 'string', 'max:5000'],
            'pinned' => ['sometimes', 'boolean'],
        ];
    }
}
