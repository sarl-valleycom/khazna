<?php

namespace App\Actions\Dues;

use App\Actions\Timeline\TimelineWriter;
use App\Data\DueInput;
use App\Enums\ClientEventType;
use App\Enums\DueStatus;
use App\Models\Client;
use App\Models\Due;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateManualDue
{
    public function handle(User $actor, Client $client, DueInput $input): Due
    {
        $description = $input->description !== null ? trim($input->description) : null;

        return DB::transaction(function () use ($input, $client, $description): Due {
            $due = Due::query()->create([
                'kind' => $input->kind,
                'direction' => $input->direction,
                'contract_id' => null,
                'client_id' => $client->id,
                'period' => $input->dueOn,
                'due_on' => $input->dueOn,
                'amount_due_cents' => $input->amountCents,
                'amount_paid_cents' => 0,
                'status' => DueStatus::Pending,
                'description' => $description === '' ? null : $description,
                'canceled_reason' => null,
            ]);

            app(TimelineWriter::class)->record(ClientEventType::DueCreated, $client, $due, [
                'kind' => $due->kind->value,
                'due_on' => $due->due_on?->toDateString(),
                'amount_cents' => $due->amount_due_cents,
                'manual' => true,
            ]);

            return $due;
        });
    }
}
