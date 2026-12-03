<?php

namespace App\Http\Controllers\Services;

use App\Enums\Capability;
use App\Http\Controllers\Controller;
use App\Queries\SuspensionQuery;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Services that could be suspended for non-payment (SUS-01). Khazna proposes; never automatic. */
class SuspensionController extends Controller
{
    public function __invoke(Request $request, SuspensionQuery $suspensions): Response
    {
        $actor = $this->actor($request);
        abort_unless($actor->hasCapability(Capability::BillingView), 403);

        $canSuspend = $actor->hasCapability(Capability::ServicesManage);

        return Inertia::render('services/Suspensions', [
            'thresholdDays' => SuspensionQuery::thresholdDays(),
            'rows' => $suspensions->candidates()->map(fn (array $row): array => [
                'serviceId' => $row['service']->id,
                'serviceName' => $row['service']->name,
                'clientId' => $row['service']->client_id,
                'clientName' => $row['service']->client->name ?? '',
                'dueId' => $row['due']->id,
                'dueOn' => $row['due']->due_on?->toDateString(),
                'remainingCents' => $row['due']->remainingCents(),
                'days' => $row['days'],
                'canSuspend' => $canSuspend,
            ])->values()->all(),
        ]);
    }
}
