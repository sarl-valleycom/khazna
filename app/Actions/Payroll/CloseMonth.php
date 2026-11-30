<?php

namespace App\Actions\Payroll;

use App\Actions\Payments\RecordPayment;
use App\Data\PaymentInput;
use App\Data\PayrollLineData;
use App\Enums\Direction;
use App\Enums\DueKind;
use App\Enums\DueStatus;
use App\Enums\PaymentMethod;
use App\Models\Category;
use App\Models\Due;
use App\Models\Employee;
use App\Models\Setting;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CloseMonth
{
    public function __construct(private readonly PayrollCalculator $calculator) {}

    /**
     * What closing the month would do, for every payable employee. Writes nothing (FR-SAL-05).
     *
     * @return array<int, PayrollLineData>
     */
    public function preview(CarbonImmutable $month): array
    {
        $first = $month->startOfMonth();

        return $this->lines($first, $this->calculator->payableEmployees($first));
    }

    /**
     * Create one salary due per employee for the month, in one transaction. Safe to
     * run twice: an employee who already has a due for the month is skipped (FR-SAL-04).
     *
     * An amount typed by the owner for an employee replaces the worked-out net for that
     * employee's due; everyone else gets the worked-out net.
     *
     * With `$pay`, each due that is created is also paid in full, from that employee's own
     * account on the given date, in the same transaction: if any payment is refused (or an
     * employee has no account), nothing is closed. Closing covers every employee of the
     * company, so only a user who may use every office's accounts can pay at close.
     *
     * @param  array<int|string, int>  $amounts  Amount in cents to use instead of the net, keyed by employee id.
     * @param  array{accounts: array<int|string, int|string>, method: string, paid_on: string}|null  $pay
     * @return array{created: array<int, PayrollLineData>, existing: array<int, PayrollLineData>, skipped: array<int, PayrollLineData>}
     */
    public function handle(CarbonImmutable $month, ?User $actor = null, array $amounts = [], ?array $pay = null): array
    {
        if ($pay !== null && $actor?->office_id !== null) {
            throw ValidationException::withMessages([
                'pay' => __('Paying at close covers every employee, so only a user who sees every office can do it. Close the month, then pay each salary from Triage.'),
            ]);
        }

        $first = $month->startOfMonth();
        $dueDay = max(1, min(28, (int) Setting::current(Setting::SALARY_DUE_DAY, (string) config('khazna.salary_due_day'))));
        $dueOn = $first->addMonthNoOverflow()->day($dueDay)->toDateString();
        $category = Category::named(Category::SALARIES);

        return DB::transaction(function () use ($first, $dueOn, $category, $actor, $amounts, $pay): array {
            $result = ['created' => [], 'existing' => [], 'skipped' => []];

            // Lock the people first, then read their salaries. A raise being saved at this moment
            // (SetSalary locks the same row) is either fully in these figures or waits until the
            // month is closed and is then refused as falling inside it.
            $employees = $this->calculator->payableEmployees($first, lock: true)->keyBy('id');

            foreach ($this->lines($first, $employees->values()) as $line) {
                if ($line->state !== 'ready') {
                    $result[$line->state === 'exists' ? 'existing' : 'skipped'][] = $line;

                    continue;
                }

                $employee = $employees->get($line->employeeId);

                if ($employee === null) {
                    continue;
                }

                // The unique (employee_id, period) key is the real guard against a double close,
                // even if two people press the button at the same moment.
                try {
                    $due = Due::query()->create([
                        'kind' => DueKind::Salary,
                        'direction' => Direction::Out,
                        'employee_id' => $employee->id,
                        'category_id' => $category->id,
                        'period' => $first->toDateString(),
                        'due_on' => $dueOn,
                        'amount_due_cents' => (int) ($amounts[$line->employeeId] ?? $line->netCents),
                        'amount_paid_cents' => 0,
                        'status' => DueStatus::Pending,
                        'description' => __('Salary :month', ['month' => $first->format('F Y')]),
                    ]);

                    if ($pay !== null && $actor !== null) {
                        $accountId = $pay['accounts'][$employee->id] ?? null;

                        if ($accountId === null || $accountId === '') {
                            throw ValidationException::withMessages([
                                'pay.accounts.'.$employee->id => __('Choose the account that pays :name.', ['name' => $employee->name]),
                            ]);
                        }

                        app(RecordPayment::class)->handle($actor, $due, new PaymentInput(
                            amountCents: $due->amount_due_cents,
                            accountId: (int) $accountId,
                            method: PaymentMethod::from($pay['method']),
                            paidOn: $pay['paid_on'],
                            reference: null,
                            notes: null,
                            receipt: null,
                            confirmOverpayment: false,
                        ));
                    }

                    $result['created'][] = $line;
                } catch (UniqueConstraintViolationException) {
                    $result['existing'][] = $line;
                }
            }

            return $result;
        });
    }

    /**
     * One line per employee, from one batch of lookups.
     *
     * @param  Collection<int, Employee>  $employees
     * @return array<int, PayrollLineData>
     */
    private function lines(CarbonImmutable $first, Collection $employees): array
    {
        $figures = $this->calculator->forMany($employees, $first);
        $existing = Due::query()
            ->whereNotNull('employee_id')
            ->whereDate('period', $first->toDateString())
            ->whereIn('employee_id', $employees->pluck('id')->all())
            ->get()
            ->keyBy('employee_id');

        $lines = [];

        foreach ($employees as $employee) {
            $line = $figures[$employee->id] ?? null;
            $due = $existing->get($employee->id);

            if ($line === null) {
                $lines[] = $this->line($employee, [
                    'salary' => 0, 'bonuses' => 0, 'deductions' => 0, 'advances' => 0, 'net' => 0,
                ], 'nothing', null, __('No salary is set for this month.'));

                continue;
            }

            $lines[] = match (true) {
                $due !== null => $this->line($employee, $line, 'exists', $due->id, __('Already closed.')),
                $line['net'] <= 0 => $this->line($employee, $line, 'nothing', null, __('Nothing to pay: advances and deductions cover the salary.')),
                default => $this->line($employee, $line, 'ready', null, null),
            };
        }

        return $lines;
    }

    /**
     * @param  array{salary: int, bonuses: int, deductions: int, advances: int, net: int}  $figures
     */
    private function line(Employee $employee, array $figures, string $state, ?int $dueId, ?string $note): PayrollLineData
    {
        return new PayrollLineData(
            employeeId: $employee->id,
            employeeName: $employee->name,
            salaryCents: $figures['salary'],
            bonusCents: $figures['bonuses'],
            deductionCents: $figures['deductions'],
            advanceCents: $figures['advances'],
            netCents: $figures['net'],
            state: $state,
            dueId: $dueId,
            note: $note,
        );
    }

    public static function describe(int $cents): string
    {
        return Money::fromCents($cents)->format();
    }
}
