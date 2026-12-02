<?php

namespace App\Actions\Contacts;

use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Models\Client;
use App\Models\Contact;
use App\Models\User;
use App\Support\AlgerianDate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A person left the client's company. Their row stays, so the history still names them. */
class MarkContactLeft
{
    public function __construct(private readonly TimelineWriter $timeline) {}

    public function handle(User $actor, Contact $contact, ?string $leftOn = null): Contact
    {
        return DB::transaction(function () use ($actor, $contact, $leftOn): Contact {
            $contact = Contact::query()->lockForUpdate()->findOrFail($contact->id);

            if ($contact->hasLeft()) {
                throw ValidationException::withMessages(['left_on' => __('This person has already left.')]);
            }

            $leftOn ??= AlgerianDate::todayString();

            $contact->update([
                'left_on' => $leftOn,
                'is_primary' => false,
            ]);

            SaveContact::keepOnePrimary(Client::query()->findOrFail($contact->client_id));

            [$occurredAt, $precision] = TimelineWriter::fromDate($leftOn);
            $this->timeline->record(ClientEventType::ContactLeft, $contact->client_id, $contact, [
                'name' => $contact->name,
            ], occurredAt: $occurredAt, precision: $precision, actor: $actor);

            return $contact;
        });
    }
}
