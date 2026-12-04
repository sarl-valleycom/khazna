<?php

namespace App\Http\Controllers\Services;

use App\Actions\Credentials\RemoveCredential;
use App\Actions\Monitors\EnsureDefaultMonitors;
use App\Actions\Services\AssignService;
use App\Actions\Services\ChangeServiceStatus;
use App\Actions\Services\CreateService;
use App\Actions\Services\ReplaceService;
use App\Actions\Services\ServiceAttributes;
use App\Actions\Services\ServiceBilling;
use App\Actions\Services\UpdateService;
use App\Data\AttachmentData;
use App\Data\NoteData;
use App\Data\ServiceDeadlineData;
use App\Data\ServiceFiltersData;
use App\Data\ServiceRowData;
use App\Data\ServiceShowData;
use App\Enums\AttachmentKind;
use App\Enums\Capability;
use App\Enums\ContractStatus;
use App\Enums\Cycle;
use App\Enums\DeadlineKind;
use App\Enums\EventCategory;
use App\Enums\ManagedBy;
use App\Enums\NoteKind;
use App\Enums\ServiceEndReason;
use App\Enums\ServiceKind;
use App\Enums\ServiceStatus;
use App\Enums\ServiceTransition;
use App\Http\Controllers\Controller;
use App\Http\Requests\Services\ServiceRequest;
use App\Http\Requests\Services\ServiceStatusRequest;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Note;
use App\Models\Service;
use App\Models\ServiceDeadline;
use App\Models\ServiceStatusChange;
use App\Models\ServiceType;
use App\Models\Supplier;
use App\Models\User;
use App\Queries\DeadlineQuery;
use App\Queries\MonitorHistoryQuery;
use App\Queries\ServiceBillingQuery;
use App\Queries\ServiceFormOptions;
use App\Queries\ServiceIndexQuery;
use App\Queries\SuspensionQuery;
use App\Support\AlgerianDate;
use App\Support\Deadlines\DefaultDeadlines;
use App\Support\Deadlines\Mismatch;
use App\Support\PaidThrough;
use App\Support\Vault\VaultPanel;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ServiceController extends Controller
{
    /** Every client's services (SVC-07). */
    public function index(Request $request, ServiceIndexQuery $query): Response
    {
        $this->authorize('viewAny', Service::class);

        $actor = $this->actor($request);
        $filters = ServiceFiltersData::fromRequest($request);
        $services = $query->handle($actor, $filters);
        $paidThrough = PaidThrough::forServices($services->getCollection()->map(fn (Service $service): int => $service->id)->all());

        return Inertia::render('services/Index', [
            'services' => $services->getCollection()
                ->map(fn (Service $service): ServiceRowData => ServiceRowData::fromService($service, $paidThrough[$service->id] ?? null))
                ->values()
                ->all(),
            'total' => $services->total(),
            'page' => $services->currentPage(),
            'perPage' => $services->perPage(),
            'filters' => $filters,
            'kinds' => array_map(fn (ServiceKind $kind): array => ['value' => $kind->value, 'label' => $kind->label()], ServiceKind::cases()),
            'statuses' => array_map(fn (ServiceStatus $status): array => ['value' => $status->value, 'label' => $status->label()], ServiceStatus::cases()),
            'managedBy' => array_map(fn (ManagedBy $owner): array => ['value' => $owner->value, 'label' => $owner->label()], ManagedBy::cases()),
            'users' => User::query()->where('active', true)->orderBy('name')->get(['id', 'name'])->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name])->all(),
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name'])->map(fn (Supplier $supplier): array => ['id' => $supplier->id, 'name' => $supplier->name])->all(),
            'legacyCount' => Service::query()->whereHas('client')->where('is_legacy', true)->count(),
            'canClassify' => $actor->can('classify', Service::class),
        ]);
    }

    public function show(
        Request $request,
        Service $service,
        ServiceBillingQuery $billing,
        ServiceFormOptions $options,
        MonitorHistoryQuery $monitors,
        EnsureDefaultMonitors $defaultMonitors,
        SuspensionQuery $suspensions,
        VaultPanel $vault,
    ): Response {
        $this->authorize('view', $service);

        $actor = $this->actor($request);
        $service->load(['client', 'serviceType', 'assignee:id,name', 'supplier:id,name', 'replacedBy:id,name,reference']);
        $client = $service->clientOrFail();
        $canSeeMoney = $actor->can('view-billing');

        $today = AlgerianDate::today();
        $canManage = $actor->can('update', $service);
        $deadlines = $service->deadlines()
            ->with(['assignee:id,name', 'handler:id,name'])
            ->orderByRaw("CASE WHEN status IN ('open', 'missed') THEN 0 ELSE 1 END")
            ->orderBy('due_on')
            ->get()
            ->each(fn (ServiceDeadline $deadline) => $deadline->setRelation('service', $service));
        $pending = $deadlines->filter(fn (ServiceDeadline $deadline): bool => $deadline->status->isPending());
        $proposals = app(DeadlineQuery::class)->proposals($pending);
        $names = DeadlineQuery::userNames();

        $notes = $service->notes()->with('author:id,name')->latest()->get();
        $history = $service->statusChanges()->with('changer:id,name')->get();

        return Inertia::render('services/Show', [
            'service' => ServiceShowData::fromService(
                $service,
                $actor,
                PaidThrough::forService($service),
                Service::query()->where('replaced_by_service_id', $service->id)->first(['id', 'name', 'reference']),
                AlgerianDate::today(),
            ),
            'transitions' => $actor->can('update', $service)
                ? array_map(fn (ServiceTransition $transition): array => [
                    'value' => $transition->value,
                    'label' => $transition->label(),
                    'needsReason' => $transition->needsReason(),
                ], ServiceTransition::availableFrom($service->status))
                : [],
            'endReasons' => array_values(array_map(
                fn (ServiceEndReason $reason): array => ['value' => $reason->value, 'label' => $reason->label()],
                array_filter(ServiceEndReason::cases(), fn (ServiceEndReason $reason): bool => $reason !== ServiceEndReason::Replaced),
            )),
            'history' => $history->map(fn (ServiceStatusChange $change): array => [
                'id' => $change->id,
                'from' => $change->from_status?->label(),
                'to' => $change->to_status->label(),
                'toStatus' => $change->to_status->value,
                'endReason' => $change->end_reason?->label(),
                'reason' => $change->reason,
                'effectiveOn' => $change->effective_on->toDateString(),
                'by' => $change->changer?->name,
            ])->values()->all(),
            'billing' => $billing->income($actor, $service),
            'cost' => $billing->cost($actor, $service),
            'canSeeMoney' => $canSeeMoney,
            'notes' => $notes->where('kind', '!=', NoteKind::Runbook)->map(fn (Note $note): NoteData => NoteData::fromNote($note, $actor))->values()->all(),
            'runbooks' => $notes->where('kind', NoteKind::Runbook)->map(fn (Note $note): NoteData => NoteData::fromNote($note, $actor))->values()->all(),
            'attachments' => $service->attachments()->with('uploader:id,name')->latest()->get()
                ->map(fn ($attachment): AttachmentData => AttachmentData::fromAttachment($attachment, $actor))
                ->values()
                ->all(),
            'attachmentKinds' => array_map(fn (AttachmentKind $kind): array => ['value' => $kind->value, 'label' => $kind->label()], AttachmentKind::cases()),
            'noteKinds' => array_map(fn (NoteKind $kind): array => ['value' => $kind->value, 'label' => $kind->label()], [NoteKind::Note, NoteKind::Runbook, NoteKind::Decision, NoteKind::Warning]),
            'eventCategories' => array_map(fn (EventCategory $category): array => [
                'value' => $category->value,
                'label' => $category->label(),
            ], array_values(array_filter(EventCategory::cases(), fn (EventCategory $category): bool => $canSeeMoney || $category !== EventCategory::Billing))),
            'users' => User::query()->where('active', true)->orderBy('name')->get(['id', 'name'])->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name])->all(),
            'form' => $actor->can('update', $service) ? $options->handle($actor, $client, $service->serviceType) : null,
            'deadlines' => [
                ...$pending->map(fn (ServiceDeadline $deadline): ServiceDeadlineData => ServiceDeadlineData::fromDeadline($deadline, $today, $canManage, $names, $proposals[$deadline->id] ?? null))->values()->all(),
                ...$deadlines->reject(fn (ServiceDeadline $deadline): bool => $deadline->status->isPending())->sortByDesc('handled_on')->take(5)
                    ->map(fn (ServiceDeadline $deadline): ServiceDeadlineData => ServiceDeadlineData::fromDeadline($deadline, $today, false, $names))->values()->all(),
            ],
            'deadlinePrompts' => array_values(array_map(
                fn (array $default): array => ['kind' => $default['kind']->value, 'label' => $default['kind']->dateLabel()],
                array_filter(DefaultDeadlines::for($service), fn (array $default): bool => ! $default['automatic']
                    && ! in_array($default['kind'], DefaultDeadlines::coveredKinds($service, $deadlines), true)),
            )),
            'deadlineKinds' => array_map(fn (DeadlineKind $kind): array => ['value' => $kind->value, 'label' => $kind->label()], DeadlineKind::cases()),
            'mismatches' => Mismatch::find([$service->id])->map(fn (Mismatch $mismatch): string => $mismatch->message())->values()->all(),
            // An ended service is no longer checked: its monitors stay as a record only.
            'monitors' => $monitors->forService($service, $canManage && $service->status->isLive()),
            'canAddMonitors' => $canManage && $service->status->isLive() && collect($defaultMonitors->defaults($service))
                ->contains(fn (array $default): bool => $default[1] !== null && ! $service->monitors()->where('kind', $default[0]->value)->exists()),
            'scheduledEnd' => $service->scheduled_end_on !== null && $service->status !== ServiceStatus::Ended ? [
                'on' => $service->scheduled_end_on->toDateString(),
                'reasonLabel' => $service->scheduled_end_reason?->label(),
            ] : null,
            // The prefilled reason tells when a due fell and how late it is: billing timing,
            // for people who may see billing only.
            'suspendReason' => $canManage && $canSeeMoney && $service->status === ServiceStatus::Active && $request->query('suspend') === 'non_payment'
                ? $suspensions->reasonFor($service)
                : null,
            // A replacement or a new mailbox count reaches the contracts that bill this service
            // only for someone who may change them (ReplaceService, UpdateService).
            'canChangeBilling' => $this->billingContracts($service)->every(fn (Contract $contract): bool => $actor->can('update', $contract)),
            // The Credentials tab (VLT-05): never a secret, only a count without vault access.
            'vault' => $vault->forService($actor, $service),
        ]);
    }

    /** Add a service to a client, and what pays for it (SVC-04). */
    public function store(ServiceRequest $request, Client $client, CreateService $create): RedirectResponse
    {
        $this->authorize('create', Service::class);
        $this->authorize('view', $client);

        $actor = $this->actor($request);
        $validated = $request->validated();
        $type = $this->activeType((int) $validated['service_type_id']);
        $billing = $this->billing($actor, $validated['billing'] ?? []);

        $service = $create->handle(
            $actor,
            $client,
            $type,
            ServiceAttributes::from($validated, $type->kind, $client),
            ServiceStatus::from($validated['status']),
            $validated['since'] ?? null,
            $billing,
            deadlineDates: $validated['deadlines'] ?? [],
        );

        return to_route('services.show', $service, 303)->with('success', __('Service added.'));
    }

    public function update(ServiceRequest $request, Service $service, UpdateService $update): RedirectResponse
    {
        $this->authorize('update', $service);

        $actor = $this->actor($request);
        $validated = $request->validated();
        $attributes = ServiceAttributes::from($validated, $service->kind, $service->clientOrFail(), $service);

        $type = $service->serviceType;

        // Moving to another product: an offered one of the same kind (a service may keep a
        // product that was deactivated since, but not move to one).
        if (isset($validated['service_type_id']) && (int) $validated['service_type_id'] !== $service->service_type_id) {
            $type = $this->activeType((int) $validated['service_type_id']);

            if ($type->kind !== $service->kind) {
                throw ValidationException::withMessages(['service_type_id' => __('A service keeps its kind: choose a product of the same kind.')]);
            }

            $attributes['service_type_id'] = $type->id;
        }

        // An emptied name falls back to the suggestion the form shows, as on creation.
        if (($attributes['name'] ?? null) === '') {
            $attributes['name'] = $service->kind->suggestedName($attributes['hostname'] ?? $service->hostname, $type->name ?? null);
        }

        $billing = $update->handle($actor, $service, $attributes, (bool) ($validated['sync_billing'] ?? true));
        $unchanged = Contract::query()->whereKey($billing['unchanged'])->get();

        return back(303)->with('success', match (true) {
            $unchanged->isNotEmpty() && $unchanged->contains(fn (Contract $contract): bool => ! $actor->can('update', $contract)) => __('Service updated. Billing was not changed: its contract still bills the old number of mailboxes. Ask finance to change it.'),
            $unchanged->isNotEmpty() => __('Service updated. Billing was not changed: its contract still bills the old number of mailboxes.'),
            $billing['amended'] !== [] => __('Service updated. The billed quantity follows the new mailbox count.'),
            default => __('Service updated.'),
        });
    }

    /** Start, go live, suspend, resume, end or reactivate (SVC-05). */
    public function status(ServiceStatusRequest $request, Service $service, ChangeServiceStatus $change, RemoveCredential $removeCredentials): RedirectResponse
    {
        $this->authorize('update', $service);

        $actor = $this->actor($request);
        $validated = $request->validated();
        $transition = ServiceTransition::from($validated['transition']);
        // Its credentials go only when the person chose so and may use the vault (VLT-15).
        $removeVault = $transition === ServiceTransition::End
            && ($validated['credentials'] ?? 'keep') === 'remove'
            && $actor->hasCapability(Capability::VaultUse);

        [$outcome, $removed] = DB::transaction(fn (): array => [
            $change->handle(
                $actor,
                $service,
                $transition,
                $validated['effective_on'] ?? null,
                $validated['reason'] ?? null,
                isset($validated['end_reason']) ? ServiceEndReason::from($validated['end_reason']) : null,
                (bool) ($validated['cancel_contract'] ?? true),
                deadlineDates: $validated['deadlines'] ?? [],
            ),
            $removeVault ? $removeCredentials->forService($actor, $service->id) : 0,
        ]);

        $messages = array_filter([
            __('Service updated.'),
            $removed > 0 ? trans_choice('{1} Its credential was removed.|[2,*] Its :count credentials were removed.', $removed) : null,
            $outcome['canceled'] !== [] ? trans_choice('{1} Its contract was canceled.|[2,*] :count contracts were canceled.', count($outcome['canceled'])) : null,
            $outcome['amended'] !== [] ? __('It no longer appears on its contract; dues generated before today keep their amount and can be adjusted on the contract.') : null,
            $outcome['kept'] !== [] ? __('Its billing was left as it is: check the contract.') : null,
        ]);

        return back(303)->with('success', implode(' ', $messages));
    }

    /** End a service in favour of a new one, which takes over its billing. */
    public function replace(ServiceRequest $request, Service $service, ReplaceService $replace): RedirectResponse
    {
        $this->authorize('update', $service);
        $this->authorize('create', Service::class);

        $actor = $this->actor($request);
        $validated = $request->validated();
        $service->loadMissing('client');
        $type = $this->activeType((int) $validated['service_type_id']);

        $successor = $replace->handle(
            $actor,
            $service,
            $type,
            ServiceAttributes::from($validated, $type->kind, $service->clientOrFail()),
            ServiceStatus::from($validated['status']),
            $validated['since'] ?? null,
            (bool) ($validated['move_billing'] ?? true),
            $validated['deadlines'] ?? [],
        );

        // Lines not moved (unticked, or on a contract this person may not change) keep billing
        // the ended service until someone moves them: say so, the toast is the only hint.
        $stillBilling = $this->billingContracts($service);

        return to_route('services.show', $successor, 303)->with('success', match (true) {
            $stillBilling->isEmpty() => __('Service replaced.'),
            $stillBilling->contains(fn (Contract $contract): bool => ! $actor->can('update', $contract)) => __('Service replaced. Billing was not moved: its contract still bills the old service. Ask finance to move the line to the new one.'),
            default => __('Service replaced. Billing was not moved: its contract still bills the old service.'),
        });
    }

    public function assign(Request $request, Service $service, AssignService $assign): RedirectResponse
    {
        $this->authorize('update', $service);

        $validated = $request->validate([
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('active', true)],
        ]);

        $assign->handle(
            $this->actor($request),
            $service,
            isset($validated['user_id']) ? User::query()->findOrFail((int) $validated['user_id']) : null,
        );

        return back(303)->with('success', __('Service assigned.'));
    }

    /**
     * Services to pick for a contract line: a client's (any status), or, for a supplier's
     * contract, any client's by search.
     */
    public function options(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Service::class);

        $clientId = $request->integer('client_id');
        $q = is_string($request->query('q')) ? trim((string) $request->query('q')) : '';

        if ($clientId <= 0 && mb_strlen($q) < 2) {
            return response()->json(['services' => []]);
        }

        $query = Service::query()->visibleTo($this->actor($request))->with('client:id,name');

        if ($clientId > 0) {
            $query->where('client_id', $clientId);
        }

        if ($q !== '') {
            ServiceIndexQuery::search($query, $q);
        }

        return response()->json([
            'services' => $query->orderByRaw("status = 'ended'")->orderBy('name')->limit(50)->get()
                ->map(fn (Service $service): array => [
                    'id' => $service->id,
                    'name' => $service->name,
                    'reference' => $service->reference,
                    'kind' => $service->kind->value,
                    'clientName' => $service->client->name ?? '',
                    'ended' => $service->status === ServiceStatus::Ended,
                    'mailboxCount' => $service->kind === ServiceKind::Email ? ($service->details['mailbox_count'] ?? null) : null,
                ])->values()->all(),
        ]);
    }

    /**
     * The running contracts that bill a service now.
     *
     * @return Collection<int, Contract>
     */
    private function billingContracts(Service $service): Collection
    {
        return Contract::query()
            ->where('client_id', $service->client_id)
            ->whereIn('status', [ContractStatus::Active->value, ContractStatus::Paused->value])
            ->whereHas('items', fn ($query) => $query->where('service_id', $service->id)->current())
            ->get();
    }

    private function activeType(int $id): ServiceType
    {
        $type = ServiceType::query()->find($id);

        if ($type === null || ! $type->active) {
            throw ValidationException::withMessages(['service_type_id' => __('This product is no longer offered. Choose another one.')]);
        }

        return $type;
    }

    /** @param  array<string, mixed>  $input */
    private function billing(User $actor, array $input): ServiceBilling
    {
        $mode = $input['mode'] ?? 'none';
        $quantity = (int) ($input['quantity'] ?? 1);
        $unit = (int) ($input['unit_amount_cents'] ?? 0);

        if ($mode === 'existing') {
            $contract = Contract::query()->findOrFail((int) $input['contract_id']);
            $this->authorize('update', $contract);

            return ServiceBilling::existing($contract->id, $quantity, $unit);
        }

        if ($mode === 'new') {
            $this->authorize('create', Contract::class);

            return ServiceBilling::newContract(
                Cycle::from((string) $input['cycle']),
                (string) $input['starts_on'],
                $quantity,
                $unit,
                (bool) ($input['auto_renew'] ?? true),
            );
        }

        return ServiceBilling::none();
    }
}
