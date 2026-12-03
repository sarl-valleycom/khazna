<?php

namespace App\Http\Controllers\Clients;

use App\Actions\Clients\UpdateClient;
use App\Enums\ContractStatus;
use App\Enums\Direction;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\ContractItem;
use App\Models\Service;
use App\Queries\ClientIndexQuery;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** What is missing or doubtful in the client data, each line linking to the fix. */
class DataQualityController extends Controller
{
    public function index(Request $request): Response
    {
        $actor = $this->actor($request);
        abort_unless($actor->can('create', Client::class), 403);

        $placeholders = ClientIndexQuery::placeholderPhones()->pluck('shared.phone')->all();

        $withoutPhone = Client::query()->where(fn (Builder $query) => app(ClientIndexQuery::class)->withoutRealPhone($query))->orderBy('name')->get(['id', 'name', 'code', 'phone']);
        $withoutContacts = Client::query()->whereDoesntHave('contacts', fn (Builder $query) => $query->whereNull('left_on'))->count();
        $withoutNif = $actor->can('viewLegal', Client::class)
            ? Client::query()->where('kind', 'company')->where(fn (Builder $query) => $query->whereNull('nif')->orWhere('nif', ''))->count()
            : null;

        // Same name once spaces, case and punctuation are ignored: probably entered twice.
        $duplicates = Client::query()->get(['id', 'name', 'code'])
            ->groupBy(fn (Client $client): string => preg_replace('/[^a-z0-9]/', '', mb_strtolower($client->name)) ?? '')
            ->filter(fn ($group, $key): bool => $key !== '' && $group->count() > 1)
            ->map(fn ($group): array => $group->map(fn (Client $client): array => ['id' => $client->id, 'name' => $client->name, 'code' => $client->code])->values()->all())
            ->values()
            ->all();

        return Inertia::render('clients/DataQuality', [
            'placeholderPhones' => array_map(fn (string $phone): array => [
                'phone' => $phone,
                'display' => Phone::formatLocal($phone) ?? $phone,
                'clients' => Client::query()->where('phone', $phone)->count(),
            ], $placeholders),
            'withoutPhone' => $withoutPhone->map(fn (Client $client): array => [
                'id' => $client->id,
                'name' => $client->name,
                'code' => $client->code,
                'phone' => Phone::formatLocal($client->phone) ?? $client->phone,
            ])->values()->all(),
            'withoutContactsCount' => $withoutContacts,
            'withoutNifCount' => $withoutNif,
            'duplicates' => $duplicates,
            'legacyServices' => $actor->can('viewAny', Service::class) ? $this->legacyServices() : null,
            'canClassify' => $actor->can('classify', Service::class),
            'unlinkedLines' => $actor->can('view-billing') ? $this->unlinkedLines() : null,
        ]);
    }

    /** @return list<array{id: int, reference: string|null, name: string, clientId: int, clientName: string}> */
    private function legacyServices(): array
    {
        return array_values(Service::query()
            ->whereHas('client')
            ->where('is_legacy', true)
            ->with('client:id,name')
            ->orderBy('id')
            ->get()
            ->map(fn (Service $service): array => [
                'id' => $service->id,
                'reference' => $service->reference,
                'name' => $service->name,
                'clientId' => $service->client_id,
                'clientName' => $service->client->name ?? '',
            ])->all());
    }

    /**
     * Current lines of running client contracts that point to no service: a fee or a
     * discount is fine, anything recurring should say what it pays for.
     *
     * @return list<array{id: int, description: string, contractId: int, contractName: string, clientId: int, clientName: string}>
     */
    private function unlinkedLines(): array
    {
        $lines = ContractItem::query()
            ->current()
            ->whereNull('service_id')
            ->where('unit_amount_cents', '>', 0)
            ->whereHas('contract', fn (Builder $query) => $query
                ->where('direction', Direction::In)
                ->whereIn('status', [ContractStatus::Active, ContractStatus::Paused])
                ->whereHas('client'))
            ->with('contract.client:id,name')
            ->orderBy('contract_id')
            ->orderBy('id')
            ->get();

        $rows = [];

        foreach ($lines as $line) {
            $contract = $line->contract;

            if ($contract === null) {
                continue;
            }

            $rows[] = [
                'id' => $line->id,
                'description' => $line->description,
                'contractId' => $contract->id,
                'contractName' => $contract->displayName(),
                'clientId' => (int) $contract->client_id,
                'clientName' => $contract->client->name ?? '',
            ];
        }

        return $rows;
    }

    /** Removes a placeholder number from every client that has it: no number is better than a fake one. */
    public function clearPlaceholderPhone(Request $request, UpdateClient $update): RedirectResponse
    {
        $actor = $this->actor($request);
        abort_unless($actor->can('create', Client::class), 403);

        $validated = $request->validate(['phone' => ['required', 'string', 'max:20']]);
        $isPlaceholder = in_array($validated['phone'], ClientIndexQuery::placeholderPhones()->pluck('shared.phone')->all(), true);

        abort_unless($isPlaceholder, 422, __('Only a number shared by several clients can be cleared here.'));

        $count = DB::transaction(function () use ($actor, $update, $validated): int {
            $clients = Client::query()->where('phone', $validated['phone'])->get();
            $clients->each(fn (Client $client) => $update->handle($actor, $client, ['phone' => null]));

            return $clients->count();
        });

        return back(303)->with('success', trans_choice('{1} The number was removed from one client.|[2,*] The number was removed from :count clients.', $count));
    }
}
