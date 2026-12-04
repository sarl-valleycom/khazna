<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Contact;
use App\Models\Service;
use App\Support\Hostname;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The Ctrl+K search: clients by name, code, legal name, phone or (for those who may read it)
 * NIF, people by name or phone, and services by name, reference, domain or identifier (a
 * package name finds its app).
 */
class SearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Client::class);

        $q = $request->query('q');
        $q = is_string($q) ? trim($q) : '';

        if (mb_strlen($q) < 2) {
            return response()->json(['clients' => [], 'contacts' => [], 'services' => []]);
        }

        $term = '%'.addcslashes($q, '\\%_').'%';
        // A client code ("C-0123") is matched by its code, not by its digits against every phone.
        $digits = preg_match('/^c-?\d+$/i', $q) === 1 ? '' : ltrim(preg_replace('/\D/', '', $q) ?? '', '0');

        // Someone who may not read a NIF must not find a client by one either: a match would tell them whose it is.
        $byNif = $request->user()?->can('viewLegal', Client::class) === true;

        $clients = Client::query()
            ->where(function (Builder $query) use ($term, $digits, $byNif): void {
                $query->where('name', 'like', $term)
                    ->orWhere('code', 'like', $term)
                    ->orWhere('legal_name', 'like', $term);

                if (strlen($digits) >= 3) {
                    $query->orWhere('phone', 'like', '%'.$digits.'%')
                        ->when($byNif, fn (Builder $query) => $query->orWhere('nif', 'like', '%'.$digits.'%'));
                }
            })
            ->orderBy('name')
            ->limit(8)
            ->get(['id', 'name', 'code', 'lifecycle']);

        $contacts = Contact::query()
            ->whereHas('client')
            ->where(function (Builder $query) use ($term, $digits): void {
                $query->where('name', 'like', $term)->orWhere('email', 'like', $term);

                if (strlen($digits) >= 3) {
                    $query->orWhere('phone', 'like', '%'.$digits.'%');
                }
            })
            ->with('client:id,name')
            ->orderBy('name')
            ->limit(8)
            ->get();

        $services = $request->user()?->can('viewAny', Service::class) ? $this->services($q, $term) : collect();

        return response()->json([
            'services' => $services->map(fn (Service $service): array => [
                'id' => $service->id,
                'name' => $service->name,
                'reference' => $service->reference,
                'target' => $service->hostname ?? $service->identifier,
                'clientName' => $service->client->name ?? '',
                'status' => $service->status->label(),
                'url' => '/services/'.$service->id,
            ])->values()->all(),
            'clients' => $clients->map(fn (Client $client): array => [
                'id' => $client->id,
                'name' => $client->name,
                'code' => $client->code,
                'lifecycle' => $client->lifecycle->label(),
                'url' => '/clients/'.$client->id,
            ])->values()->all(),
            'contacts' => $contacts->map(fn (Contact $contact): array => [
                'id' => $contact->id,
                'name' => $contact->name,
                'clientName' => $contact->client->name ?? '',
                'phone' => Phone::formatLocal($contact->phone) ?? $contact->phone,
                'left' => $contact->left_on !== null,
                'url' => '/clients/'.$contact->client_id.'?tab=contacts',
            ])->values()->all(),
        ]);
    }

    /**
     * Live services first: an ended one still answers, below the ones running.
     *
     * @return Collection<int, Service>
     */
    private function services(string $q, string $term): Collection
    {
        $host = Hostname::normalize($q);
        $hostTerm = $host === null ? $term : '%'.addcslashes($host, '\\%_').'%';

        return Service::query()
            ->whereHas('client')
            ->where(function (Builder $query) use ($term, $hostTerm): void {
                $query->where('name', 'like', $term)
                    ->orWhere('reference', 'like', $term)
                    ->orWhere('hostname', 'like', $hostTerm)
                    ->orWhere('identifier', 'like', $term);
            })
            ->with('client:id,name')
            ->orderByRaw("CASE WHEN status = 'ended' THEN 1 ELSE 0 END")
            ->orderBy('name')
            ->limit(8)
            ->get();
    }
}
