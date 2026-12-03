<?php

namespace App\Http\Requests\Contracts;

use App\Enums\CurrentPeriodStatus;
use App\Support\AlgerianDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CurrentPeriodsRequest extends FormRequest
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
            'rows' => ['required', 'array', 'min:1', 'max:200'],
            'rows.*.contract_id' => ['required', 'integer', 'distinct'],
            // Partly paid periods are settled afterwards from the due itself, with the exact amount.
            'rows.*.status' => ['required', Rule::in([CurrentPeriodStatus::PaidBeforeKhazna->value, CurrentPeriodStatus::Unpaid->value])],
            'rows.*.paid_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.AlgerianDate::today()->toDateString()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rows.required' => __('Choose what happened to at least one period.'),
            'rows.*.paid_on.before_or_equal' => __('A payment made before Khazna cannot be dated in the future.'),
        ];
    }
}
