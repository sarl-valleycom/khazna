<?php

namespace App\Http\Controllers\Clients;

use App\Data\ClientFiltersData;
use App\Data\ClientRowData;
use App\Data\ClientShowData;
use App\Data\ContractData;
use App\Data\DueRowData;
use App\Data\PaymentRowData;
use App\Enums\ContractStatus;
use App\Enums\Direction;
use App\Enums\DueKind;
use App\Enums\DueStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clients\ClientRequest;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Due;
use App\Models\Payment;
use App\Models\User;
use App\Queries\ClientIndexQuery;
use App\Queries\PaymentAccountOptionsQuery;
use App\Support\Money;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ClientController extends Controller
{
    public function index(Request $request, ClientIndexQuery $query): Response
    {
        $this->authorize('viewAny', Client::class);

        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $filters = ClientFiltersData::fromRequest($request);
        $clients = $query->handle($filters);

        return Inertia::render('clients/Index', [
            'clients' => $clients->getCollection()
                ->map(fn (Client $client): ClientRowData => ClientRowData::fromClient($client, $actor))
                ->values()
                ->all(),
            'total' => $clients->total(),
            'page' => $clients->currentPage(),
            'perPage' => $clients->perPage(),
            'sort' => $filters->sort,
            'direction' => $filters->direction,
            'filters' => $filters,
            'canImport' => $actor->can('import', Client::class),
        ]);
    }

    public function show(Request $request, Client $client): Response
    {
        $this->authorize('view', $client);

        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $contracts = $client->contracts()
            ->visibleTo($actor)
            ->withParties()
            ->orderByDesc('starts_on')
            ->get();

        $openDues = $client->dues()
            ->visibleTo($actor)
            ->whereIn('status', [DueStatus::Pending->value, DueStatus::Partial->value])
            ->withParties()
            ->with('postponements.user:id,name')
            ->orderByRaw('due_on is null')
            ->orderBy('due_on')
            ->orderBy('id')
            ->get();

        $payments = Payment::query()
            ->visibleTo($actor)
            ->whereHas('due', fn ($query) => $query->where('client_id', $client->id))
            ->with(['due.client:id,name', 'account:id,name,office_id', 'recorder:id,name'])
            ->orderByDesc('paid_on')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        // Company-wide like the dues, so it agrees with what they show as paid. The payment
        // list above stays limited to the accounts the viewer may see.
        $totalCollected = (int) Payment::query()
            ->notReversed()
            ->whereHas('due', fn ($query) => $query->visibleTo($actor)->where('client_id', $client->id)->where('direction', Direction::In->value))
            ->sum('amount_cents');

        $paymentOptions = app(PaymentAccountOptionsQuery::class)->handle($actor, [$client->id]);

        return Inertia::render('clients/Show', [
            'client' => ClientShowData::fromClient($client, $actor),
            'contracts' => $contracts
                ->map(fn (Contract $contract): ContractData => ContractData::fromContract($contract, $actor))
                ->values()
                ->all(),
            'openDues' => $openDues
                ->map(fn (Due $due): DueRowData => DueRowData::fromDue($due, $actor))
                ->values()
                ->all(),
            'payments' => $payments
                ->map(fn (Payment $payment): PaymentRowData => PaymentRowData::fromPayment($payment, $actor))
                ->values()
                ->all(),
            'totalCollectedCents' => $totalCollected,
            'totalCollectedFormatted' => Money::fromCents($totalCollected)->format(),
            'paymentAccounts' => $paymentOptions['accounts'],
            'paymentDefaults' => $paymentOptions['defaults'],
            'canCreateDue' => $actor->can('create', Due::class),
            'dueKinds' => $this->dueKinds(),
            'dueDirections' => $this->dueDirections(),
        ]);
    }

    public function store(ClientRequest $request): RedirectResponse
    {
        $this->authorize('create', Client::class);

        Client::query()->create($this->attributes($request));

        return to_route('clients.index', [], 303)->with('success', __('Client created.'));
    }

    public function update(ClientRequest $request, Client $client): RedirectResponse
    {
        $this->authorize('update', $client);

        $client->update($this->attributes($request));

        return to_route('clients.show', $client, 303)->with('success', __('Client updated.'));
    }

    public function destroy(Client $client): RedirectResponse
    {
        $this->authorize('delete', $client);

        $hasOpenDues = $client->dues()
            ->whereIn('status', [DueStatus::Pending->value, DueStatus::Partial->value])
            ->exists();
        $hasLiveContracts = $client->contracts()
            ->whereIn('status', [ContractStatus::Active->value, ContractStatus::Paused->value])
            ->exists();

        if ($hasOpenDues || $hasLiveContracts) {
            return back(303)->with('error', __('This client still has open dues or live contracts. Cancel the contracts and settle or cancel the dues first.'));
        }

        $client->delete();

        return to_route('clients.index', [], 303)->with('success', __('Client deleted.'));
    }

    /**
     * @return array{name: string, contact: string|null, phone: string, email: string|null, address: string|null, notes: string|null}
     */
    private function attributes(ClientRequest $request): array
    {
        $validated = $request->validated();
        $phone = Phone::normalize($validated['phone']);

        if ($phone === null) {
            throw ValidationException::withMessages([
                'phone' => __('Enter a valid Algerian mobile number, for example 0550 12 34 56.'),
            ]);
        }

        return [
            'name' => trim($validated['name']),
            'contact' => $this->nullable($validated['contact'] ?? null),
            'phone' => $phone,
            'email' => $this->nullable($validated['email'] ?? null),
            'address' => $this->nullable($validated['address'] ?? null),
            'notes' => $this->nullable($validated['notes'] ?? null),
        ];
    }

    private function nullable(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function dueKinds(): array
    {
        return array_map(fn (DueKind $kind): array => [
            'value' => $kind->value,
            'label' => $kind->label(),
        ], DueKind::cases());
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function dueDirections(): array
    {
        return array_map(fn (Direction $direction): array => [
            'value' => $direction->value,
            'label' => $direction->label(),
        ], Direction::cases());
    }
}
