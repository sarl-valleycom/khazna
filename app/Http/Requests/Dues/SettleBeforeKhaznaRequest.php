<?php

namespace App\Http\Requests\Dues;

use App\Support\AlgerianDate;
use Illuminate\Foundation\Http\FormRequest;

class SettleBeforeKhaznaRequest extends FormRequest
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
            'amount_cents' => ['required', 'integer', 'min:1', 'max:100000000000000'],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.AlgerianDate::today()->toDateString()],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'paid_on.before_or_equal' => __('A payment made before Khazna cannot be dated in the future.'),
        ];
    }
}
