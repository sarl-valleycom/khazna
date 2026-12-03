<?php

namespace App\Http\Requests\Services;

use App\Enums\DeadlineKind;
use App\Enums\ServiceEndReason;
use App\Enums\ServiceTransition;
use App\Support\AlgerianDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ServiceStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'effective_on.before_or_equal' => __('This date cannot be in the future.'),
            'end_reason.required_if' => __('Choose why the service ends.'),
        ];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'transition' => ['required', Rule::enum(ServiceTransition::class)],
            'effective_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.AlgerianDate::todayString()],
            'reason' => ['nullable', 'string', 'max:1000'],
            // "Replaced" belongs to the replace action, which names the successor.
            'end_reason' => ['nullable', 'required_if:transition,end', Rule::enum(ServiceEndReason::class)->except(ServiceEndReason::Replaced)],
            'cancel_contract' => ['sometimes', 'boolean'],
            // Its credentials, when it ends (VLT-15): kept to hand over to the client, or removed.
            'credentials' => ['nullable', 'in:keep,remove'],
            // The provider dates asked when it goes live (DL-01), keyed by deadline kind.
            'deadlines' => ['sometimes', 'array:'.implode(',', DeadlineKind::values())],
            'deadlines.*' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
