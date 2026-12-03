<?php

namespace App\Http\Controllers\Contracts;

use App\Actions\Contracts\ChangeContractStatus;
use App\Actions\Contracts\CreateContract;
use App\Actions\Contracts\UpdateContract;
use App\Actions\Services\EndContractServices;
use App\Data\ContractClientOptionData;
use App\Data\ContractData;
use App\Data\ContractFiltersData;
use App\Data\ContractInput;
use App\Data\ContractLineData;
use App\Data\DueRowData;
use App\Data\MilestoneData;
use App\Enums\Capability;
use App\Enums\CategoryKind;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Enums\Cycle;
use App\Http\Controllers\Controller;
use App\Http\Requests\Contracts\ContractRequest;
use App\Http\Requests\Contracts\ContractStatusRequest;
use App\Models\Category;
use App\Models\Client;
use App\Models\Contract;
use App\Models\ContractItem;
use App\Models\Due;
use App\Models\Milestone;
use App\Models\Service;
use App\Models\Supplier;
use App\Models\User;
use App\Queries\ContractIndexQuery;
use App\Queries\PaymentAccountOptionsQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContractController extends Controller
{
    public function index(Request $request, ContractIndexQuery $query): Response
    {
        $this->authorize('viewAny', Contract::class);

        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $filters = ContractFiltersData::fromRequest($request);
        $contracts = $query->handle($actor, $filters);

        return Inertia::render('contracts/Index', [
            'contracts' => $contracts->getCollection()
                ->map(fn (Contract $contract): ContractData => ContractData::fromContract($contract, $actor))
                ->values()
                ->all(),
            'total' => $contracts->total(),
            'page' => $contracts->currentPage(),
            'perPage' => $contracts->perPage(),
            'sort' => $filters->sort,
            'direction' => $filters->direction,
            'filters' => $filters,
            'clients' => $this->clients($actor),
            'statuses' => $this->statuses(),
            'cycles' => $this->cycles(),
            'types' => $this->types($actor),
            'suppliers' => $this->suppliers($actor),
            'categories' => $this->categories($actor),
            'cancelServices' => (object) $this->cancelServices($actor, array_values($contracts->getCollection()->map(fn (Contract $contract): int => $contract->id)->all())),
        ]);
    }

    public function show(Request $request, Contract $contract): Response
    {
        $this->authorize('view', $contract);

        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $contract->load(['client:id,name', 'supplier:id,name', 'category:id,name']);

        $dues = $contract->dues()
            ->visibleTo($actor)
            ->withParties()
            ->with('postponements.user:id,name')
            ->orderByRaw('due_on is null')
            ->orderBy('due_on')
            ->orderBy('id')
            ->get();

        $paymentOptions = app(PaymentAccountOptionsQuery::class)->handle($actor, $contract->client_id === null ? [] : [$contract->client_id]);
        $lines = $contract->items()->current()->with('service:id,name,reference')->orderBy('id')->get();

        return Inertia::render('contracts/Show', [
            'contract' => ContractData::fromContract($contract, $actor),
            'paymentAccounts' => $paymentOptions['accounts'],
            'paymentDefaults' => $paymentOptions['defaults'],
            'dues' => $dues
                ->map(fn (Due $due): DueRowData => DueRowData::fromDue($due, $actor))
                ->values()
                ->all(),
            'milestones' => $contract->type === ContractType::CustomProject
                ? $contract->milestones()->with('due')->get()
                    ->map(fn (Milestone $milestone): MilestoneData => MilestoneData::fromMilestone($milestone, $actor->can('manageMilestones', $contract)))
                    ->values()
                    ->all()
                : [],
            'lines' => $lines->map(fn (ContractItem $item): ContractLineData => ContractLineData::fromItem($item))->values()->all(),
            'cancelServices' => $this->cancelServices($actor, [$contract->id])[$contract->id] ?? [],
            'clients' => $this->clients($actor),
            'cycles' => $this->cycles(),
            'types' => $this->types($actor),
            'suppliers' => $this->suppliers($actor),
            'categories' => $this->categories($actor),
        ]);
    }

    public function store(ContractRequest $request, CreateContract $create): RedirectResponse
    {
        $this->authorize('create', Contract::class);

        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $input = ContractInput::fromRequest($request);

        if ($input->currentPeriod?->recordsHistory() === true) {
            $this->authorize('recordHistory', Due::class);
        }

        $contract = $create->handle($actor, $input);

        return to_route('contracts.show', $contract, 303)->with('success', __('Contract created.'));
    }

    public function update(ContractRequest $request, Contract $contract, UpdateContract $update): RedirectResponse
    {
        $this->authorize('update', $contract);

        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $update->handle($contract, $actor, ContractInput::fromRequest($request));

        return to_route('contracts.show', $contract, 303)->with('success', __('Contract updated.'));
    }

    /**
     * Pause, resume or cancel. Canceling proposes ending the services only this contract
     * bills (architecture 6); they end in the same transaction when the person confirms.
     */
    public function status(ContractStatusRequest $request, Contract $contract, ChangeContractStatus $change, EndContractServices $services): RedirectResponse
    {
        $this->authorize('changeStatus', $contract);

        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $validated = $request->validated();
        $target = ContractStatus::from($validated['status']);
        $reason = $validated['reason'] ?? null;

        $outcome = DB::transaction(function () use ($change, $services, $actor, $contract, $target, $reason, $validated): array {
            $change->handle($contract, $target, $reason);

            return $target === ContractStatus::Canceled && $contract->client_id !== null
                ? $services->handle($actor, $contract, $reason, (bool) ($validated['end_services'] ?? false))
                : ['ended' => [], 'kept' => []];
        });

        $messages = array_filter([
            __('Contract status updated.'),
            $outcome['ended'] !== [] ? trans_choice('{1} Its service :names was ended.|[2,*] Its services were ended: :names.', count($outcome['ended']), ['names' => implode(', ', $outcome['ended'])]) : null,
            $outcome['kept'] !== [] ? trans_choice('{1} :names is still live: end it on its page once it stops.|[2,*] Still live: :names. End them on their pages once they stop.', count($outcome['kept']), ['names' => implode(', ', $outcome['kept'])]) : null,
        ]);

        return back(303)->with('success', implode(' ', $messages));
    }

    public function attachment(Contract $contract): StreamedResponse
    {
        $this->authorize('view', $contract);

        $path = $contract->attachment_path;

        if ($path === null || ! Storage::disk('local')->exists($path)) {
            abort(404);
        }

        return Storage::disk('local')->response(
            $path,
            $contract->attachment_name ?? 'contract-attachment',
            [
                'Content-Type' => $contract->attachment_mime ?? 'application/octet-stream',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ],
            'inline',
        );
    }

    /**
     * @return list<ContractClientOptionData>
     */
    private function clients(User $actor): array
    {
        $clients = Client::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Client $client): ContractClientOptionData => ContractClientOptionData::fromClient($client))
            ->all();

        return array_values($clients);
    }

    /**
     * Contract types the user may create. Costs are not for account managers.
     *
     * @return array<int, array{value: string, label: string}>
     */
    private function types(User $actor): array
    {
        return collect(ContractRequest::creatableTypes())
            ->map(fn (string $value): ContractType => ContractType::from($value))
            ->reject(fn (ContractType $type): bool => $type === ContractType::RecurringCost && ! $actor->hasCapability(Capability::CostsManage))
            ->map(fn (ContractType $type): array => ['value' => $type->value, 'label' => $type->label()])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{id: int, name: string}>
     */
    private function suppliers(User $actor): array
    {
        if (! $actor->hasCapability(Capability::CostsManage)) {
            return [];
        }

        return Supplier::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Supplier $supplier): array => ['id' => $supplier->id, 'name' => $supplier->name])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{id: int, name: string}>
     */
    private function categories(User $actor): array
    {
        if (! $actor->hasCapability(Capability::CostsManage)) {
            return [];
        }

        return Category::query()
            ->where('kind', CategoryKind::Cost)
            ->where('active', true)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Category $category): array => ['id' => $category->id, 'name' => $category->name])
            ->values()
            ->all();
    }

    /**
     * For each contract, the live services only it bills, offered for ending when it is
     * canceled. Only for people who manage services.
     *
     * @param  list<int>  $contractIds
     * @return array<int, list<array{id: int, name: string}>>
     */
    private function cancelServices(User $actor, array $contractIds): array
    {
        if (! $actor->hasCapability(Capability::ServicesManage)) {
            return [];
        }

        return array_map(
            fn (array $services): array => array_map(fn (Service $service): array => ['id' => $service->id, 'name' => $service->name], $services),
            app(EndContractServices::class)->candidates($contractIds),
        );
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function statuses(): array
    {
        return array_map(fn (ContractStatus $status): array => [
            'value' => $status->value,
            'label' => $status->label(),
        ], ContractStatus::cases());
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function cycles(): array
    {
        return array_map(fn (Cycle $cycle): array => [
            'value' => $cycle->value,
            'label' => $cycle->label(),
        ], [Cycle::Monthly, Cycle::Quarterly, Cycle::Yearly]);
    }
}
