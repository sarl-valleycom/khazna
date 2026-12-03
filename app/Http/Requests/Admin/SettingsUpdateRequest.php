<?php

namespace App\Http\Requests\Admin;

use App\Support\Renewals\RenewalLadder;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SettingsUpdateRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'week_start' => ['required', Rule::in(['saturday', 'sunday', 'monday'])],
            'reminder_template' => ['required', 'string', 'max:1000'],
            'currency_label' => ['required', 'string', 'max:10'],
            'salary_due_day' => ['required', 'integer', 'min:1', 'max:28'],
            // How many days after delivery a milestone falls due. Optional so older callers keep working.
            'milestone_payment_term_days' => ['sometimes', 'integer', 'min:0', 'max:365'],

            // Phase 07. Optional for the same reason.
            'renewal_ladder' => ['sometimes', 'array:'.implode(',', array_keys(RenewalLadder::DEFAULT_STEPS))],
            'renewal_ladder.*' => ['required', 'string', 'max:120', function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || preg_match('/^\s*[+-]?\d{1,3}(\s*,\s*[+-]?\d{1,3})*\s*,?\s*$/', $value) !== 1) {
                    $fail(__('Write the days separated by commas, negative before the renewal date: -30, -7, 0, 7.'));

                    return;
                }

                foreach (explode(',', $value) as $part) {
                    if (trim($part) !== '' && abs((int) $part) > 366) {
                        $fail(__('Each step must be within a year of the renewal date.'));

                        return;
                    }
                }
            }],
            'renewal_templates' => ['sometimes', 'array:'.implode(',', RenewalLadder::PHASES)],
            'renewal_templates.*' => ['array:'.implode(',', RenewalLadder::LANGUAGES)],
            'renewal_templates.*.*' => ['required', 'string', 'max:1000'],
            'store_target_api_month' => ['sometimes', 'integer', 'min:1', 'max:12'],
            'store_target_api_day' => ['required_with:store_target_api_month', 'integer', 'min:1', 'max:31', function (string $attribute, mixed $value, Closure $fail): void {
                if (! checkdate((int) $this->input('store_target_api_month'), (int) $value, 2000)) {
                    $fail(__('That day does not exist in that month.'));
                }
            }],
            'suspension_after_days' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'monitor_quiet_days' => ['sometimes', 'integer', 'min:0', 'max:60'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'renewal_ladder.*' => 'notice ladder',
            'renewal_templates.*.*' => 'renewal message',
            'store_target_api_day' => 'day',
        ];
    }
}
