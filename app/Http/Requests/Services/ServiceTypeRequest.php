<?php

namespace App\Http\Requests\Services;

use App\Enums\Cycle;
use App\Enums\ServiceKind;
use App\Models\ServiceType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ServiceTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.unique' => __('This kind already has a product with that name.'),
            'kind.prohibited' => __('The kind of a catalog entry cannot be changed: its services depend on it.'),
        ];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $existing = $this->route('serviceType');
        $kind = $existing instanceof ServiceType ? $existing->kind->value : $this->input('kind');

        return [
            'kind' => [$existing instanceof ServiceType ? 'prohibited' : 'required', Rule::enum(ServiceKind::class)],
            'name' => [
                'required', 'string', 'max:255',
                Rule::unique('service_types', 'name')->where('kind', $kind)->ignore($existing instanceof ServiceType ? $existing->id : null),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'default_cycle' => ['nullable', Rule::in([Cycle::Monthly->value, Cycle::Quarterly->value, Cycle::Yearly->value])],
            'default_unit_amount_cents' => ['nullable', 'integer', 'min:0', 'max:99999999999999'],
            'unit_label' => ['nullable', 'string', 'max:20'],
            'default_supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')->whereNull('deleted_at')],
            'warranty_months' => ['nullable', 'integer', 'min:0', 'max:60'],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
