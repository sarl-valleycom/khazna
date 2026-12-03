<?php

namespace App\Actions\Interactions;

use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Models\Interaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CompleteFollowUp
{
    public function __construct(private readonly TimelineWriter $timeline) {}

    public function handle(User $actor, Interaction $interaction): Interaction
    {
        return DB::transaction(function () use ($actor, $interaction): Interaction {
            $interaction = Interaction::query()->lockForUpdate()->findOrFail($interaction->id);

            if ($interaction->follow_up_on === null || $interaction->follow_up_done_at !== null) {
                throw ValidationException::withMessages(['follow_up' => __('There is no open follow-up on this interaction.')]);
            }

            $interaction->update(['follow_up_done_at' => now()]);

            $this->timeline->record(ClientEventType::FollowUpCompleted, $interaction->client_id, $interaction, [
                'summary' => $interaction->summary,
            ], actor: $actor);

            return $interaction;
        });
    }
}
