<?php

namespace App\Http\Requests\Services;

use App\Enums\Cycle;
use App\Enums\DeadlineKind;
use App\Enums\ManagedBy;
use App\Enums\ServiceStatus;
use App\Models\Service;
use App\Support\AlgerianDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The service form: adding (with its billing), editing, or the successor of a replacement.
 * Details are validated by the kind's own class (ServiceAttributes), not here.
 */
class ServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'service_type_id.required' => __('Choose what the service is.'),
            'billing.contract_id.required_if' => __('Choose the contract that bills it.'),
            'billing.cycle.required_if' => __('Choose how often it is billed.'),
            'billing.unit_amount_cents.required_if' => __('Enter the price.'),
            'since.before_or_equal' => __('This date cannot be in the future.'),
        ];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $editing = $this->route('service') instanceof Service && ! $this->routeIs('services.replace');
        $today = AlgerianDate::todayString();
        $billed = ['existing', 'new'];

        return [
            'service_type_id' => [$editing ? 'sometimes' : 'required', 'integer', Rule::exists('service_types', 'id')],
            'name' => ['nullable', 'string', 'max:255'],
            'hostname' => ['nullable', 'string', 'max:255'],
            'identifier' => ['nullable', 'string', 'max:255'],
            'managed_by' => ['sometimes', Rule::enum(ManagedBy::class)],
            'supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')->whereNull('deleted_at')],
            'description' => ['nullable', 'string', 'max:5000'],
            'warranty_until' => ['nullable', 'date_format:Y-m-d'],
            'details' => ['sometimes', 'nullable', 'array'],
            'sync_billing' => ['sometimes', 'boolean'],

            'status' => [$editing ? 'prohibited' : 'required', Rule::in([ServiceStatus::Pending->value, ServiceStatus::InProgress->value, ServiceStatus::Active->value])],
            'since' => [$editing ? 'prohibited' : 'nullable', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'deadlines' => [$editing ? 'prohibited' : 'sometimes', 'array:'.implode(',', DeadlineKind::values())],
            'deadlines.*' => ['nullable', 'date_format:Y-m-d'],

            'billing' => [$editing || $this->routeIs('services.replace') ? 'prohibited' : 'sometimes', 'array'],
            'billing.mode' => ['required_with:billing', Rule::in(['none', ...$billed])],
            'billing.contract_id' => ['nullable', 'required_if:billing.mode,existing', 'integer'],
            'billing.quantity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'billing.unit_amount_cents' => ['nullable', Rule::requiredIf(fn (): bool => in_array($this->input('billing.mode'), $billed, true)), 'integer', 'min:1', 'max:99999999999999'],
            'billing.cycle' => ['nullable', 'required_if:billing.mode,new', Rule::in([Cycle::Monthly->value, Cycle::Quarterly->value, Cycle::Yearly->value])],
            'billing.starts_on' => ['nullable', 'required_if:billing.mode,new', 'date_format:Y-m-d'],
            'billing.auto_renew' => ['sometimes', 'boolean'],

            'move_billing' => [$this->routeIs('services.replace') ? 'sometimes' : 'prohibited', 'boolean'],
        ];
    }
}
