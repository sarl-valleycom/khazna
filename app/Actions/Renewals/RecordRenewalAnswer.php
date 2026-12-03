<?php

namespace App\Actions\Renewals;

use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Enums\RenewalState;
use App\Models\Contract;
use App\Models\Due;
use App\Models\User;
use App\Support\AlgerianDate;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Where a renewal stands with the client (REN-04): told about it (by phone, in person), or
 * agreed to renew. Either counts as contact on the ladder. A refusal is DeclineRenewal.
 */
class RecordRenewalAnswer
{
    public function __construct(
        private readonly LocateRenewal $locate,
        private readonly TimelineWriter $timeline,
    ) {}

    public function handle(User $actor, Contract $contract, string $renewalOn, RenewalState $state, ?string $note = null): Due
    {
        if ($state === RenewalState::Declined) {
            throw new InvalidArgumentException('A declined renewal goes through DeclineRenewal.');
        }

        $note = $note !== null && trim($note) !== '' ? trim($note) : null;

        return DB::transaction(function () use ($actor, $contract, $renewalOn, $state, $note): Due {
            $due = $this->locate->due($contract, $renewalOn);

            $due->forceFill(['renewal_state' => $state, 'renewal_state_at' => AlgerianDate::now()->utc()])->save();

            $this->timeline->record(
                $state === RenewalState::Confirmed ? ClientEventType::RenewalConfirmed : ClientEventType::RenewalNotified,
                $due->client_id,
                $due,
                array_filter(['renewal_on' => $renewalOn, 'note' => $note], fn (mixed $value): bool => $value !== null),
                actor: $actor,
            );

            return $due;
        });
    }
}
