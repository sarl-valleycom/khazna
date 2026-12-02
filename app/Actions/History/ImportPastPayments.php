<?php

namespace App\Actions\History;

use App\Actions\Dues\GenerateDues;
use App\Actions\Payments\SettleDueBeforeKhazna;
use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Enums\ContractType;
use App\Models\Contract;
use App\Models\Due;
use App\Models\User;
use App\Support\AlgerianDate;
use App\Support\AuditContext;
use App\Support\BillingPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Brings a subscription's paid years from before Khazna into it: one due per past period,
 * each settled into the History account at its own amount (prices change over the years).
 * Periods already in Khazna are skipped, so running it again adds nothing twice.
 *
 * Each payment appears on the timeline at the date it was paid, marked as imported; one
 * more event records who imported them and when.
 */
class ImportPastPayments
{
    public function __construct(
        private readonly GenerateDues $generateDues,
        private readonly SettleDueBeforeKhazna $settle,
        private readonly TimelineWriter $timeline,
    ) {}

    /**
     * @param  list<array{period: string, amount_cents: int, paid_on?: string|null}>  $rows
     * @return array{recorded: int, skipped: int}
     */
    public function handle(User $actor, Contract $contract, array $rows, ?CarbonImmutable $today = null): array
    {
        $today = $today?->startOfDay() ?? AlgerianDate::today();

        if ($contract->type === ContractType::CustomProject || $contract->cycle->months() <= 0) {
            throw ValidationException::withMessages(['rows' => __('Past payments are imported for recurring contracts only.')]);
        }

        $current = BillingPeriod::currentStart($contract, $today)?->toDateString() ?? $contract->starts_on->toDateString();

        foreach ($rows as $index => $row) {
            $period = CarbonImmutable::parse($row['period'], 'Africa/Algiers')->startOfDay();

            if (! BillingPeriod::isPeriodStart($contract, $period) || $period->toDateString() > $current) {
                throw ValidationException::withMessages([
                    "rows.$index.period" => __(':date is not a past period of this contract.', ['date' => $period->format('d M Y')]),
                ]);
            }
        }

        return DB::transaction(function () use ($actor, $contract, $rows): array {
            $recorded = 0;
            $skipped = 0;
            $total = 0;
            $periods = [];

            foreach ($rows as $row) {
                $period = CarbonImmutable::parse($row['period'], 'Africa/Algiers')->startOfDay();

                $exists = Due::query()->where('contract_id', $contract->id)->whereDate('period', $period->toDateString())->exists();

                if ($exists) {
                    $skipped++;

                    continue;
                }

                // The due of an old period is bookkeeping, not news: only its payment is told.
                $due = $this->timeline->quietly(fn (): Due => $this->generateDues->ensurePeriod($contract, $period));

                if ($due->amount_due_cents !== (int) $row['amount_cents']) {
                    app(AuditContext::class)->withReason(__('Price of that year, imported from before Khazna.'), fn () => $due->update([
                        'amount_due_cents' => (int) $row['amount_cents'],
                    ]));
                }

                $this->timeline->asImport(fn () => $this->settle->handle(
                    $actor,
                    $due,
                    (int) $row['amount_cents'],
                    $row['paid_on'] ?? $period->toDateString(),
                    __('Imported from before Khazna.'),
                ));

                $recorded++;
                $total += (int) $row['amount_cents'];
                $periods[] = $period->toDateString();
            }

            if ($recorded > 0) {
                sort($periods);
                $this->timeline->record(ClientEventType::PastPaymentsImported, $contract->client_id, $contract, [
                    'count' => $recorded,
                    'total_cents' => $total,
                    'from' => $periods[0],
                    'to' => end($periods),
                ], actor: $actor);
            }

            return ['recorded' => $recorded, 'skipped' => $skipped];
        });
    }
}
