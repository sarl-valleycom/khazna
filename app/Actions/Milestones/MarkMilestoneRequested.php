<?php

namespace App\Actions\Milestones;

use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Models\Due;
use App\Models\Milestone;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MarkMilestoneRequested
{
    /** Record that the client has been asked to pay for this milestone (FR-MIL-03). */
    public function handle(Milestone $milestone): Milestone
    {
        return DB::transaction(function () use ($milestone): Milestone {
            $milestone = Milestone::query()->lockForUpdate()->findOrFail($milestone->id);

            if ($milestone->requested_at !== null) {
                throw ValidationException::withMessages([
                    'milestone' => __('The client was already asked to pay for this milestone.'),
                ]);
            }

            $milestone->update(['requested_at' => now()]);

            $due = Due::query()->where('milestone_id', $milestone->id)->first();
            app(TimelineWriter::class)->record(ClientEventType::MilestoneRequested, $due?->client_id, $milestone, [
                'label' => $milestone->label,
                'amount_cents' => $milestone->amount_cents,
            ]);

            return $milestone->refresh();
        });
    }
}
