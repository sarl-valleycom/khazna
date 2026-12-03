<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Contact;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The Ctrl+K search: clients by name, code, legal name or NIF, and people by name or phone. */
class SearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Client::class);

        $q = $request->query('q');
        $q = is_string($q) ? trim($q) : '';

        if (mb_strlen($q) < 2) {
            return response()->json(['clients' => [], 'contacts' => []]);
        }

        $term = '%'.addcslashes($q, '\\%_').'%';
        // A client code ("C-0123") is matched by its code, not by its digits against every phone.
        $digits = preg_match('/^c-?\d+$/i', $q) === 1 ? '' : ltrim(preg_replace('/\D/', '', $q) ?? '', '0');

        $clients = Client::query()
            ->where(function (Builder $query) use ($term, $digits): void {
                $query->where('name', 'like', $term)
                    ->orWhere('code', 'like', $term)
                    ->orWhere('legal_name', 'like', $term);

                if (strlen($digits) >= 3) {
                    $query->orWhere('phone', 'like', '%'.$digits.'%')->orWhere('nif', 'like', '%'.$digits.'%');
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

        return response()->json([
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
}
