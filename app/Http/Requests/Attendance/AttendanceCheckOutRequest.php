<?php

namespace App\Http\Requests\Attendance;

use App\Rules\NotInTheFuture;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The owner checks out an employee who is still marked as working, at the
 * time they really stopped.
 */
class AttendanceCheckOutRequest extends FormRequest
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
            // An Algiers wall-clock value from a datetime-local input.
            'ended_at' => ['required', 'date_format:Y-m-d\TH:i', new NotInTheFuture(__('The end time cannot be in the future.'))],
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ended_at.required' => __('Give the time the employee stopped working.'),
            'reason.required' => __('A reason is required for a manual attendance change.'),
        ];
    }
}
