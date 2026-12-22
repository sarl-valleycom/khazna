<?php

namespace App\Http\Requests\Contracts;

use App\Data\ContractInput;
use App\Enums\CategoryKind;
use App\Enums\ContractType;
use App\Enums\CurrentPeriodStatus;
use App\Enums\Cycle;
use App\Enums\MilestoneTrigger;
use App\Models\Contract;
use App\Support\AlgerianDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ContractRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return list<string> */
    public static function creatableTypes(): array
    {
        return [ContractType::SaasRenewal->value, ContractType::CustomProject->value, ContractType::RecurringCost->value];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'supplier_id.required' => __('Choose the supplier this cost is paid to.'),
            'category_id.required' => __('Choose a category for this cost.'),
            'type.in' => __('The type of a contract cannot be changed.'),
            'client_id.prohibited' => __('A recurring cost is paid to a supplier, not a client.'),
            'supplier_id.prohibited' => __('Only a recurring cost has a supplier.'),
            'category_id.prohibited' => __('Only a recurring cost has a category.'),
            'milestones.required' => __('Add at least one milestone: a project is paid in stages.'),
            'milestones.prohibited' => __('Milestones are set when a project is created, and rebalanced from its page.'),
            'current_period.prohibited' => __('Only a new recurring contract can be an existing subscription.'),
            'starts_on.before_or_equal' => __('The current period of an existing subscription has already started: choose a date on or before today.'),
            'ends_on.after_or_equal' => __('The end date must be on or after the start date, and an existing subscription must still run today.'),
            'paid_before_cents.required_if' => __('Enter the part of the current period that was paid before Khazna.'),
            'paid_before_cents.lt' => __('A partly paid period was paid less than the full amount. For the full amount choose "Paid before Khazna".'),
            'amount_cents.required_without' => __('Enter the amount, or add the contract\'s lines.'),
            'lines.*.quantity.min' => __('The quantity is at least 1.'),
            'paid_before_on.before_or_equal' => __('A payment made before Khazna cannot be dated in the future.'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // On an update the contract's own type decides what is validated: a type that is not
        // sent (or is wrong) must not turn a cost into a SaaS renewal.
        $existing = $this->route('contract');
        $creating = ! $existing instanceof Contract;
        $type = $existing instanceof Contract ? $existing->type->value : $this->input('type');
        $isCost = $type === ContractType::RecurringCost->value;
        $isProject = $type === ContractType::CustomProject->value;
        // An existing subscription: created now, but its current period started before today.
        $existingSubscription = $creating && ! $isProject && $this->filled('current_period');
        $today = AlgerianDate::today()->toDateString();

        return [
            // Optional so existing callers keep creating SaaS renewals; fixed once a contract exists.
            // On an update it may be left out, but if sent it has to be the contract's own.
            'type' => ['sometimes', Rule::in($existing instanceof Contract ? [$existing->type->value] : self::creatableTypes())],
            // The form always sends every id key, so the ones that do not apply arrive as null:
            // "prohibited" is an implicit rule, so without "nullable" the integer rule would reject them.
            'client_id' => [
                $isCost ? 'prohibited' : 'required',
                'nullable',
                'integer',
                Rule::exists('clients', 'id')->whereNull('deleted_at'),
            ],
            'supplier_id' => [
                $isCost ? 'required' : 'prohibited',
                'nullable',
                'integer',
                Rule::exists('suppliers', 'id')->whereNull('deleted_at'),
            ],
            'category_id' => [
                $isCost ? 'required' : 'prohibited',
                'nullable',
                'integer',
                Rule::exists('categories', 'id')->where('kind', CategoryKind::Cost->value)->where('active', true),
            ],
            // Lines say what is billed; the amount is their total. A bare amount still works: it is one line.
            'title' => ['nullable', 'string', 'max:255'],
            'amount_cents' => ['required_without:lines', 'nullable', 'integer', 'min:1', 'max:99999999999999'],
            'lines' => ['sometimes', 'array', 'min:1', 'max:50'],
            'lines.*.id' => ['nullable', 'integer'],
            'lines.*.service_id' => ['nullable', 'integer'],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'lines.*.unit_amount_cents' => ['required', 'integer', 'min:-99999999999999', 'max:99999999999999'],
            // A project is a single agreement paid in milestones, so its cycle is always "once".
            'cycle' => [
                $isProject ? 'sometimes' : 'required',
                Rule::in($isProject ? [Cycle::Once->value] : [Cycle::Monthly->value, Cycle::Quarterly->value, Cycle::Yearly->value]),
            ],
            'starts_on' => ['required', 'date_format:Y-m-d', ...($existingSubscription ? ['before_or_equal:'.$today] : [])],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on', ...($existingSubscription ? ['after_or_equal:'.$today] : [])],
            // Always nullable: an edit may send the key empty (pages opened before the dialog
            // stopped sending it still do), and the enum rule rejects null.
            'current_period' => [
                ...($creating && ! $isProject ? [] : ['prohibited']),
                'nullable',
                Rule::enum(CurrentPeriodStatus::class),
            ],
            'paid_before_cents' => [
                'nullable',
                'required_if:current_period,'.CurrentPeriodStatus::PartlyPaid->value,
                'integer',
                'min:1',
                ...($this->has('lines') ? [] : ['lt:amount_cents']),
            ],
            'paid_before_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'auto_renew' => [$isProject ? 'sometimes' : 'required', 'boolean'],
            // Only a project being created has milestones; elsewhere an empty list is the same as none.
            'milestones' => $isProject && $creating
                ? ['required', 'array', 'min:1', 'max:50']
                : ['prohibited', 'array'],
            'milestones.*.label' => ['required', 'string', 'max:255'],
            'milestones.*.mode' => ['required', Rule::in(['percent', 'amount'])],
            'milestones.*.value' => ['required', 'numeric', 'min:0'],
            'milestones.*.trigger' => ['required', Rule::in(MilestoneTrigger::values())],
            'milestones.*.due_on' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
        ];
    }

    /**
     * With lines, the amount is their total: a partly paid period is checked against it here,
     * since the plain "lt:amount_cents" rule has no amount to compare with.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $lines = $this->input('lines');
            $paid = $this->input('paid_before_cents');

            if (! is_array($lines) || ! is_numeric($paid) || $validator->errors()->hasAny(['lines', 'lines.*', 'paid_before_cents'])) {
                return;
            }

            /** @var list<array{quantity: int|string, unit_amount_cents: int|string}> $rows */
            $rows = array_values(array_filter($lines, 'is_array'));

            if ((int) $paid >= ContractInput::linesTotal($rows)) {
                $validator->errors()->add('paid_before_cents', __('A partly paid period was paid less than the full amount. For the full amount choose "Paid before Khazna".'));
            }
        }];
    }
}
