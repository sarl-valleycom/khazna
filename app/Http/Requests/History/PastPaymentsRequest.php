<?php

namespace App\Http\Requests\History;

use App\Support\AlgerianDate;
use Illuminate\Foundation\Http\FormRequest;

class PastPaymentsRequest extends FormRequest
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
            'rows' => ['required', 'array', 'min:1', 'max:120'],
            'rows.*.period' => ['required', 'date_format:Y-m-d', 'distinct'],
            'rows.*.amount_cents' => ['required', 'integer', 'min:1', 'max:100000000000000'],
            'rows.*.paid_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.AlgerianDate::todayString()],
        ];
    }
}
