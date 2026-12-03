<?php

namespace App\Http\Controllers\Today;

use App\Data\InteractionData;
use App\Data\RenewalRowData;
use App\Data\ServiceDeadlineData;
use App\Enums\Capability;
use App\Enums\Direction;
use App\Enums\DueStatus;
use App\Enums\RenewalDeclineReason;
use App\Http\Controllers\Controller;
use App\Models\Credential;
use App\Models\Due;
use App\Models\Interaction;
use App\Models\Monitor;
use App\Models\ServiceDeadline;
use App\Queries\DeadlineQuery;
use App\Queries\RenewalQuery;
use App\Queries\SuspensionQuery;
use App\Support\AlgerianDate;
use App\Support\Deadlines\Mismatch;
use App\Support\Renewals\Renewal;
use App\Support\Today\MonitorRows;
use App\Support\Vault\VaultRows;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Where each person starts the day (TOD-01, TOD-02): what is due from them, each section
 * shown only to someone with the capability it needs, ten rows each with a link to all.
 */
class TodayController extends Controller
{
    private const ROWS = 10;

    public function __invoke(
        Request $request,
        RenewalQuery $renewals,
        DeadlineQuery $deadlines,
        SuspensionQuery $suspensions,
    ): Response {
        $actor = $this->actor($request);
        $today = AlgerianDate::today();
        $billing = $actor->hasCapability(Capability::BillingView);
        $services = $actor->hasCapability(Capability::ServicesView);
        $canManageServices = $actor->hasCapability(Capability::ServicesManage);

        $sections = [];

        if ($actor->hasCapability(Capability::NotesManage)) {
            $followUps = Interaction::query()
                ->openFollowUps()
                ->whereHas('client')
                ->where('follow_up_user_id', $actor->id)
                ->whereDate('follow_up_on', '<=', $today->toDateString())
                ->with(['client:id,name', 'contact:id,name', 'followUpUser:id,name'])
                ->orderBy('follow_up_on')
                ->orderBy('id')
                ->get();

            $sections['followUps'] = [
                'count' => $followUps->count(),
                'rows' => $followUps->take(self::ROWS)->map(fn (Interaction $interaction): InteractionData => InteractionData::fromInteraction($interaction))->values()->all(),
            ];
        }

        if ($billing) {
            $toContact = $renewals->toContactToday($actor, $today);
            $sections['renewals'] = [
                'count' => $toContact->count(),
                'rows' => $toContact->take(self::ROWS)->map(fn (Renewal $renewal): RenewalRowData => RenewalRowData::fromRenewal($renewal, $actor, $today))->values()->all(),
            ];
        }

        if ($services) {
            $urgent = $deadlines->urgent($today);
            $found = (clone $urgent)->with(['service.client:id,name', 'assignee:id,name', 'handler:id,name'])->orderBy('due_on')->orderBy('id')->limit(self::ROWS)->get();
            $names = DeadlineQuery::userNames();

            $sections['deadlines'] = [
                'count' => $urgent->count(),
                'rows' => $found->map(fn (ServiceDeadline $deadline): ServiceDeadlineData => ServiceDeadlineData::fromDeadline($deadline, $today, $canManageServices, $names))->values()->all(),
            ];

            $failing = MonitorRows::failing();
            $sections['monitors'] = [
                'count' => $failing->count(),
                'rows' => (clone $failing)->with('service.client:id,name')->orderByRaw("CASE WHEN status = 'down' THEN 0 ELSE 1 END")->orderBy('last_changed_at')->limit(self::ROWS)->get()
                    ->map(fn (Monitor $monitor): array => MonitorRows::row($monitor))->values()->all(),
            ];

            $mismatches = Mismatch::find();
            $sections['mismatches'] = [
                'count' => $mismatches->count(),
                'rows' => $mismatches->take(self::ROWS)->map(fn (Mismatch $mismatch): array => [
                    'serviceId' => $mismatch->deadline->service_id,
                    'serviceName' => $mismatch->deadline->service->name ?? '',
                    'clientName' => $mismatch->deadline->service?->client->name ?? '',
                    'message' => $mismatch->message(),
                ])->values()->all(),
            ];
        }

        if ($billing) {
            $overdue = Due::query()
                ->visibleTo($actor)
                ->where('direction', Direction::In->value)
                ->whereNotNull('client_id')
                ->whereHas('client')
                ->whereIn('status', [DueStatus::Pending->value, DueStatus::Partial->value])
                ->whereDate('due_on', '<', $today->toDateString());

            $sections['overdue'] = [
                'count' => (clone $overdue)->count(),
                'rows' => $overdue->with('client:id,name')->orderBy('due_on')->orderBy('id')->limit(self::ROWS)->get()
                    ->map(fn (Due $due): array => [
                        'id' => $due->id,
                        'clientId' => (int) $due->client_id,
                        'clientName' => $due->client->name ?? '',
                        'dueOn' => $due->due_on?->toDateString(),
                        'daysLate' => $due->due_on !== null ? AlgerianDate::daysBetween($due->due_on, $today) : 0,
                        'remainingCents' => $due->remainingCents(),
                    ])->values()->all(),
            ];

            $candidates = $suspensions->candidates($today);
            $sections['suspensions'] = [
                'count' => $candidates->count(),
                'rows' => $candidates->take(self::ROWS)->map(fn (array $row): array => [
                    'serviceId' => $row['service']->id,
                    'serviceName' => $row['service']->name,
                    'clientName' => $row['service']->client->name ?? '',
                    'dueOn' => $row['due']->due_on?->toDateString(),
                    'days' => $row['days'],
                    'canSuspend' => $canManageServices,
                ])->values()->all(),
            ];
        }

        if ($actor->hasCapability(Capability::VaultUse)) {
            // Secrets due to be changed, the most overdue first (VLT-13), and credentials of
            // services that ended, by client, to hand over or remove (VLT-15).
            $lists = [
                'rotations' => VaultRows::rotationDue($today),
                'handovers' => VaultRows::ofEndedServices(),
            ];

            foreach ($lists as $key => $query) {
                $ordered = (clone $query)->with(['client:id,name', 'service:id,name']);

                if ($key === 'rotations') {
                    $ordered->orderByRotationDue();
                } else {
                    $ordered->orderBy('client_id')->orderBy('label');
                }

                $sections[$key] = [
                    'count' => $query->count(),
                    'rows' => $ordered->limit(self::ROWS)->get()
                        ->map(fn (Credential $credential): array => VaultRows::row($credential))->values()->all(),
                ];
            }
        }

        return Inertia::render('today/Index', [
            'sections' => $sections,
            'declineReasons' => $billing
                ? collect(RenewalDeclineReason::cases())->map(fn (RenewalDeclineReason $reason): array => ['value' => $reason->value, 'label' => $reason->label()])->all()
                : [],
            'today' => $today->toDateString(),
            'userName' => $actor->name,
        ]);
    }
}
