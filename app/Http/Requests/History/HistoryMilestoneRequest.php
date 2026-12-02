<?php

namespace App\Http\Requests\History;

use App\Enums\DatePrecision;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HistoryMilestoneRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'date' => ['required', 'date_format:Y-m-d'],
            'precision' => ['required', Rule::in([DatePrecision::Day->value, DatePrecision::Month->value, DatePrecision::Year->value])],
        ];
    }
}
