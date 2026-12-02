<?php

namespace App\Http\Requests\Interactions;

use App\Enums\InteractionChannel;
use App\Enums\InteractionDirection;
use App\Enums\InteractionOutcome;
use App\Support\AlgerianDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InteractionRequest extends FormRequest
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
            'channel' => ['required', Rule::enum(InteractionChannel::class)],
            'direction' => ['required', Rule::enum(InteractionDirection::class)],
            'contact_id' => ['nullable', 'integer'],
            'occurred_at' => ['nullable', 'date_format:Y-m-d\TH:i,Y-m-d H:i,Y-m-d'],
            'summary' => ['required', 'string', 'max:255'],
            'details' => ['nullable', 'string', 'max:5000'],
            'outcome' => ['nullable', Rule::enum(InteractionOutcome::class)],
            'follow_up_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.AlgerianDate::todayString()],
            'follow_up_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('active', true)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'summary.required' => __('Say in one line what was said.'),
            'follow_up_on.after_or_equal' => __('A follow-up is today or later.'),
        ];
    }
}
