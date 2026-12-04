<?php

namespace App\Http\Controllers\Deadlines;

use App\Actions\Deadlines\DismissDeadline;
use App\Actions\Deadlines\HandleDeadline;
use App\Actions\Deadlines\SaveDeadline;
use App\Data\ServiceDeadlineData;
use App\Enums\Capability;
use App\Enums\DeadlineKind;
use App\Enums\DeadlineRecurs;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Service;
use App\Models\ServiceDeadline;
use App\Queries\DeadlineQuery;
use App\Support\AlgerianDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The deadlines page (DL-02) and what can be done on a deadline. */
class DeadlineController extends Controller
{
    public function index(Request $request, DeadlineQuery $deadlines): Response
    {
        $actor = $this->actor($request);
        abort_unless($actor->hasCapability(Capability::ServicesView), 403);

        $today = AlgerianDate::today();
        $filters = [
            'kind' => in_array($request->query('kind'), DeadlineKind::values(), true) ? (string) $request->query('kind') : null,
            'user' => $request->integer('user') > 0 ? $request->integer('user') : null,
            'client' => $request->integer('client') > 0 ? $request->integer('client') : null,
        ];
        $counts = $deadlines->counts($filters, $today);

        $requested = (string) $request->query('tab', '');
        $tab = array_key_exists($requested, DeadlineQuery::TABS)
            ? $requested
            : (collect(['overdue', 'week', 'month', 'quarter'])->first(fn (string $tab): bool => $counts[$tab] > 0) ?? 'month');

        $rows = [];

        if ($tab !== 'missing') {
            $found = $deadlines->inTab($deadlines->pending($filters), $tab, $today)
                ->with(['service.client:id,name', 'assignee:id,name', 'handler:id,name'])
                ->orderBy('due_on')
                ->orderBy('id')
                ->limit(500)
                ->get();
            $proposals = $deadlines->proposals($found);
            $names = DeadlineQuery::userNames();
            $canManage = $actor->hasCapability(Capability::ServicesManage);

            $rows = $found->map(fn (ServiceDeadline $deadline): ServiceDeadlineData => ServiceDeadlineData::fromDeadline($deadline, $today, $canManage, $names, $proposals[$deadline->id] ?? null))->all();
        }

        return Inertia::render('deadlines/Index', [
            'tab' => $tab,
            'tabs' => collect(DeadlineQuery::TABS)->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label, 'count' => $counts[$value]])->values()->all(),
            'filters' => $filters,
            'rows' => $rows,
            'missing' => $tab === 'missing' ? $deadlines->missing($filters)->all() : [],
            'kinds' => collect(DeadlineKind::cases())->map(fn (DeadlineKind $kind): array => ['value' => $kind->value, 'label' => $kind->label()])->all(),
            'users' => collect(DeadlineQuery::userNames())->map(fn (string $name, int $id): array => ['id' => $id, 'name' => $name])->values()->all(),
            'clients' => Client::query()->whereHas('services', fn ($query) => $query->live())->orderBy('name')->get(['id', 'name'])
                ->map(fn (Client $client): array => ['id' => $client->id, 'name' => $client->name])->all(),
            'canManage' => $actor->hasCapability(Capability::ServicesManage),
        ]);
    }

    public function store(Request $request, Service $service, SaveDeadline $save): RedirectResponse
    {
        $this->authorize('update', $service);

        // Ending a service closes its deadlines (07.2): a new one would never be told or listed.
        if (! $service->status->isLive()) {
            throw ValidationException::withMessages(['kind' => __('This service has ended: it has no deadlines to keep.')]);
        }

        $data = $request->validate([
            'kind' => ['required', Rule::enum(DeadlineKind::class)],
            'label' => ['nullable', 'string', 'max:255', Rule::requiredIf($request->input('kind') === DeadlineKind::Custom->value)],
            'due_on' => ['required', 'date_format:Y-m-d'],
            'recurs' => ['nullable', Rule::enum(DeadlineRecurs::class)],
            'assigned_to' => ['nullable', 'integer', Rule::exists('users', 'id')->where('active', true)],
        ]);

        $save->create($service, $data);

        return back(303)->with('success', __('Deadline added.'));
    }

    public function update(Request $request, ServiceDeadline $deadline, SaveDeadline $save): RedirectResponse
    {
        $this->authorizeDeadline($deadline);

        $data = $request->validate([
            'label' => ['nullable', 'string', 'max:255'],
            'due_on' => ['required', 'date_format:Y-m-d'],
            'assigned_to' => ['nullable', 'integer', Rule::exists('users', 'id')->where('active', true)],
        ]);

        $save->update($deadline, $data);

        return back(303)->with('success', __('Deadline updated.'));
    }

    public function handle(Request $request, ServiceDeadline $deadline, HandleDeadline $handle): RedirectResponse
    {
        $this->authorizeDeadline($deadline);

        $data = $request->validate([
            'next_on' => ['nullable', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $created = $handle->handle($this->actor($request), $deadline, $data['next_on'] ?? null, $data['note'] ?? null);

        return back(303)->with('success', count($created) > 1
            ? __('Handled on :count apps of the same Apple team.', ['count' => count($created)])
            : __('Deadline handled.'));
    }

    public function dismiss(Request $request, ServiceDeadline $deadline, DismissDeadline $dismiss): RedirectResponse
    {
        $this->authorizeDeadline($deadline);

        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        $dismiss->handle($this->actor($request), $deadline, $data['reason']);

        return back(303)->with('success', __('Deadline dismissed.'));
    }

    private function authorizeDeadline(ServiceDeadline $deadline): void
    {
        $service = Service::query()->find($deadline->service_id);
        abort_if($service === null, 404);
        $this->authorize('update', $service);
    }
}
