<?php

namespace App\Actions\Dues;

use App\Data\DueInput;
use App\Enums\DueStatus;
use App\Models\Client;
use App\Models\Due;
use App\Models\User;

class CreateManualDue
{
    public function handle(User $actor, Client $client, DueInput $input): Due
    {
        $description = $input->description !== null ? trim($input->description) : null;

        return Due::query()->create([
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
    }
}
