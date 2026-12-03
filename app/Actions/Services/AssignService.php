<?php

namespace App\Actions\Services;

use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Who looks after a service on our side (SVC-09). */
class AssignService
{
    public function __construct(private readonly TimelineWriter $timeline) {}

    public function handle(User $actor, Service $service, ?User $assignee): Service
    {
        return DB::transaction(function () use ($actor, $service, $assignee): Service {
            $service = Service::query()->lockForUpdate()->findOrFail($service->id);

            if ($service->assigned_to === $assignee?->id) {
                return $service;
            }

            $service->update(['assigned_to' => $assignee?->id]);

            $this->timeline->record(ClientEventType::ServiceAssigned, $service->client_id, $service, [
                'name' => $service->name,
                'to' => $assignee?->name,
            ], serviceId: $service->id, actor: $actor);

            return $service;
        });
    }
}
