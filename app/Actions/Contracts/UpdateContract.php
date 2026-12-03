<?php

namespace App\Actions\Contracts;

use App\Actions\Dues\CancelOpenFutureDues;
use App\Actions\Dues\GenerateDues;
use App\Actions\Timeline\TimelineWriter;
use App\Data\ContractInput;
use App\Enums\ClientEventType;
use App\Enums\ContractType;
use App\Enums\DueStatus;
use App\Models\Contract;
use App\Models\Due;
use App\Models\User;
use App\Support\AuditContext;
use BackedEnum;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class UpdateContract
{
    /** Fields that decide which dues exist. The amount is deliberately not one of them (FR-CON-04). */
    private const SCHEDULE_FIELDS = ['cycle', 'starts_on', 'ends_on', 'auto_renew'];

    /** What the timeline tells about a change: the money and the schedule. */
    private const TRACKED_FIELDS = ['title', 'cycle', 'starts_on', 'ends_on', 'auto_renew'];

    public function __construct(
        private readonly ResolveContractAttributes $attributes,
        private readonly StoreContractAttachment $storeAttachment,
        private readonly CancelOpenFutureDues $cancelDues,
        private readonly GenerateDues $generateDues,
        private readonly TimelineWriter $timeline,
        private readonly SaveContractLines $lines,
    ) {}

    public function handle(Contract $contract, User $actor, ContractInput $input): Contract
    {
        $attributes = $this->attributes->handle($actor, $input, $contract);
        $oldPath = $contract->attachment_path;
        $attachment = $input->attachment !== null
            ? $this->storeAttachment->handle($input->attachment)
            : [];

        try {
            DB::transaction(function () use ($contract, $attributes, $attachment, $actor, $input): void {
                // The amount follows the lines (SyncContractAmount), never the form directly.
                unset($attributes['amount_cents']);
                $contract->fill([...$attributes, ...$attachment]);
                // A project has no cycle to reschedule: its dues are its milestones.
                $rescheduled = $contract->type !== ContractType::CustomProject
                    && $contract->isDirty(self::SCHEDULE_FIELDS);
                $recategorized = $contract->isDirty('category_id');
                $changes = $this->changes($contract);

                // Saving the lines writes the new amount, and with it the other changes filled
                // above: one edit is one audit entry. Then whatever is left is saved.
                $lines = $this->lineChanges($contract, $input);
                $amended = $lines === null ? null : $this->lines->handle($contract, $lines, $actor);
                $contract->save();

                if ($amended !== null && $amended['amount'][0] !== $amended['amount'][1]) {
                    $changes = ['amount_cents' => $amended['amount'], ...$changes];
                }

                if ($changes !== [] || $amended !== null) {
                    $this->timeline->record(ClientEventType::ContractAmended, $contract->client_id, $contract, array_filter([
                        'changes' => $changes,
                        'lines' => $amended['lines'] ?? null,
                    ], fn (mixed $value): bool => $value !== null && $value !== []));
                }

                // Dues already generated carry the contract's category, and a payment copies the
                // category onto the ledger. Keep the ones still open in step, so cash reports
                // file them under the right category. Settled dues are history.
                if ($recategorized) {
                    Due::query()
                        ->where('contract_id', $contract->id)
                        ->whereIn('status', [DueStatus::Pending->value, DueStatus::Partial->value])
                        ->lockForUpdate()
                        ->get()
                        ->each(fn (Due $due) => app(AuditContext::class)->withReason(__('Contract updated'), fn () => $due->update([
                            'category_id' => $contract->category_id,
                        ])));
                }

                // A new schedule replaces the old one: unpaid future dues of the old
                // schedule are canceled, and the periods the new one still bills are
                // brought back. Paid and part-paid dues are never touched.
                if ($rescheduled) {
                    $this->cancelDues->handle($contract, __('Contract schedule changed.'));
                    $this->generateDues->forContract($contract, revive: true);
                }
            });
        } catch (Throwable $exception) {
            if (isset($attachment['attachment_path'])) {
                Storage::disk('local')->delete($attachment['attachment_path']);
            }

            throw $exception;
        }

        if (isset($attachment['attachment_path']) && $oldPath !== null) {
            Storage::disk('local')->delete($oldPath);
        }

        return $contract->refresh();
    }

    /**
     * The lines to save: the ones sent, or, when only an amount was sent, the single line
     * carrying it. A contract of several lines changes through its lines, not its total.
     *
     * @return list<array{id?: int|null, service_id?: int|null, description?: string|null, quantity: int, unit_amount_cents: int}>|null
     */
    private function lineChanges(Contract $contract, ContractInput $input): ?array
    {
        if ($input->lines !== null) {
            return $input->lines;
        }

        if ($input->amountCents === $contract->amount_cents) {
            return null;
        }

        $current = $contract->items()->current()->get();

        if ($current->isEmpty()) {
            return [['description' => $contract->displayName(), 'quantity' => 1, 'unit_amount_cents' => $input->amountCents]];
        }

        $line = $current->first();

        if ($current->count() > 1 || $line->quantity !== 1) {
            throw ValidationException::withMessages([
                'amount_cents' => __('This contract is billed in several lines or units: change its lines rather than its total.'),
            ]);
        }

        return [['id' => $line->id, 'service_id' => $line->service_id, 'description' => $line->description, 'quantity' => 1, 'unit_amount_cents' => $input->amountCents]];
    }

    /**
     * Tracked fields that are about to change, as plain values: [old, new].
     *
     * @return array<string, array{0: string|int|bool|null, 1: string|int|bool|null}>
     */
    private function changes(Contract $contract): array
    {
        $plain = fn (mixed $value): string|int|bool|null => match (true) {
            $value instanceof CarbonInterface => $value->toDateString(),
            $value instanceof BackedEnum => $value->value,
            is_string($value), is_int($value), is_bool($value), $value === null => $value,
            default => (string) $value,
        };

        $changes = [];

        foreach (self::TRACKED_FIELDS as $field) {
            if ($contract->isDirty($field)) {
                $changes[$field] = [$plain($contract->getOriginal($field)), $plain($contract->getAttribute($field))];
            }
        }

        return $changes;
    }
}
