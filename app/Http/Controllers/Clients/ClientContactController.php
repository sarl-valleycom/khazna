<?php

namespace App\Http\Controllers\Clients;

use App\Actions\Contacts\MarkContactLeft;
use App\Actions\Contacts\SaveContact;
use App\Http\Controllers\Controller;
use App\Http\Requests\Contacts\ContactRequest;
use App\Models\Client;
use App\Models\Contact;
use App\Support\AlgerianDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ClientContactController extends Controller
{
    public function store(ContactRequest $request, Client $client, SaveContact $save): RedirectResponse
    {
        $this->authorize('update', $client);

        $save->handle($this->actor($request), $client, null, $request->validated());

        return back(303)->with('success', __('Contact added.'));
    }

    public function update(ContactRequest $request, Client $client, Contact $contact, SaveContact $save): RedirectResponse
    {
        $this->authorize('update', $client);
        abort_unless($contact->client_id === $client->id, 404);

        $save->handle($this->actor($request), $client, $contact, $request->validated());

        return back(303)->with('success', __('Contact updated.'));
    }

    public function left(Request $request, Client $client, Contact $contact, MarkContactLeft $markLeft): RedirectResponse
    {
        $this->authorize('update', $client);
        abort_unless($contact->client_id === $client->id, 404);

        $validated = $request->validate([
            'left_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.AlgerianDate::todayString()],
        ]);

        $markLeft->handle($this->actor($request), $contact, $validated['left_on'] ?? null);

        return back(303)->with('success', __(':name is marked as having left.', ['name' => $contact->name]));
    }
}
