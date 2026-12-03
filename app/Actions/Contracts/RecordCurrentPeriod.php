<?php

namespace App\Actions\Contracts;

use App\Actions\Dues\GenerateDues;
use App\Actions\Payments\SettleDueBeforeKhazna;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Enums\CurrentPeriodStatus;
use App\Models\Contract;
use App\Models\Due;
use App\Models\User;
use App\Support\AlgerianDate;
use App\Support\BillingPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Brings the current period of a subscription that existed before Khazna into Khazna.
 * The dues engine only creates periods from today on, so the period running today would
 * otherwise never exist: its due is created here, and settled into the History account
 * when it was paid before Khazna. An unpaid one stays open, and therefore overdue.
 */
class RecordCurrentPeriod
{
    public function __construct(
        private readonly GenerateDues $generateDues,
        private readonly SettleDueBeforeKhazna $settle,
    ) {}

    public function handle(
        User $actor,
        Contract $contract,
        CurrentPeriodStatus $status,
        ?int $paidCents = null,
        ?string $paidOn = null,
        ?CarbonImmutable $today = null,
    ): Due {
        $today = $today?->startOfDay() ?? AlgerianDate::today();

        if ($contract->type === ContractType::CustomProject || $contract->status !== ContractStatus::Active) {
            throw ValidationException::withMessages([
                'current_period' => __('Only an active recurring contract has a current period to record.'),
            ]);
        }

        $start = BillingPeriod::currentStart($contract, $today);

        if ($start === null) {
            throw ValidationException::withMessages([
                'starts_on' => __('The current period of an existing subscription has already started: choose a date on or before today.'),
            ]);
        }

        if ($contract->ends_on !== null && $contract->ends_on->toDateString() < $start->toDateString()) {
            throw ValidationException::withMessages([
                'ends_on' => __('This contract ended before its current period: there is nothing to record.'),
            ]);
        }

        return DB::transaction(function () use ($actor, $contract, $status, $paidCents, $paidOn, $start): Due {
            $due = $this->generateDues->ensurePeriod($contract, $start);

            if (! $status->recordsHistory()) {
                return $due;
            }

            if (! $due->status->isOpen()) {
                throw ValidationException::withMessages([
                    'current_period' => __('The due of the period starting :date is already :status.', [
                        'date' => $start->format('d M Y'),
                        'status' => strtolower($due->status->label()),
                    ]),
                ]);
            }

            $amount = $status === CurrentPeriodStatus::PaidBeforeKhazna
                ? $due->remainingCents()
                : (int) $paidCents;

            if ($amount <= 0 || $amount > $due->remainingCents()) {
                throw ValidationException::withMessages([
                    'paid_before_cents' => __('Enter the part that was paid, less than the full amount.'),
                ]);
            }

            $this->settle->handle(
                $actor,
                $due,
                $amount,
                $paidOn ?? $start->toDateString(),
                __('Current period when the contract was brought into Khazna.'),
            );

            return $due->refresh();
        });
    }
}
