<?php

namespace App\Http\Controllers\Clients;

use App\Actions\Clients\UpdateClient;
use App\Http\Controllers\Controller;
use App\Models\Client;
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
        ]);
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
