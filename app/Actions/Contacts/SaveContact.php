<?php

namespace App\Actions\Contacts;

use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Models\Client;
use App\Models\Contact;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates or edits a contact. A client with current contacts always has exactly one
 * primary: choosing a new one moves the flag, and the first contact gets it by default.
 */
class SaveContact
{
    private const FLAGS = ['is_primary', 'is_billing', 'is_technical', 'is_decision_maker', 'phone_is_whatsapp'];

    public function __construct(private readonly TimelineWriter $timeline) {}

    /**
     * @param  array<string, mixed>  $validated
     */
    public function handle(User $actor, Client $client, ?Contact $contact, array $validated): Contact
    {
        if ($contact !== null && $contact->client_id !== $client->id) {
            throw ValidationException::withMessages(['name' => __('This contact belongs to another client.')]);
        }

        $attributes = [
            'name' => trim((string) $validated['name']),
            'job_title' => self::text($validated['job_title'] ?? null),
            'email' => ($email = self::text($validated['email'] ?? null)) === null ? null : mb_strtolower($email),
            'preferred_language' => ($validated['preferred_language'] ?? null) ?: null,
            'notes' => self::text($validated['notes'] ?? null),
        ];

        // Left out by the request when an old number that is not valid was sent back
        // unchanged: it is kept as it is until someone changes it.
        if (array_key_exists('phone', $validated)) {
            $attributes['phone'] = Phone::normalize(self::text($validated['phone']));
        }

        foreach (self::FLAGS as $flag) {
            $attributes[$flag] = (bool) ($validated[$flag] ?? false);
        }

        return DB::transaction(function () use ($actor, $client, $contact, $attributes): Contact {
            Client::query()->lockForUpdate()->findOrFail($client->id);
            $creating = $contact === null;
            $contact ??= new Contact(['client_id' => $client->id]);

            $contact->fill($attributes);

            if ($contact->hasLeft()) {
                $contact->is_primary = false;
            }

            // A landline is never on WhatsApp, whatever the box said.
            if (Phone::normalize($contact->phone) !== null && ! Phone::isMobile($contact->phone)) {
                $contact->phone_is_whatsapp = false;
            }

            $changed = array_keys($contact->getDirty());
            $contact->save();

            $this->keepOnePrimary($client, $contact);

            if ($creating) {
                $this->timeline->record(ClientEventType::ContactAdded, $client, $contact, [
                    'name' => $contact->name,
                    'job_title' => $contact->job_title,
                ], actor: $actor);
            } elseif ($changed !== []) {
                $this->timeline->record(ClientEventType::ContactUpdated, $client, $contact, [
                    'name' => $contact->name,
                    'fields' => array_values(array_diff($changed, ['updated_at'])),
                ], actor: $actor);
            }

            return $contact->refresh();
        });
    }

    /** Exactly one primary among the people still at the client. */
    public static function keepOnePrimary(Client $client, ?Contact $preferred = null): void
    {
        $current = Contact::query()->where('client_id', $client->id)->current()->orderBy('id')->get();

        if ($current->isEmpty()) {
            return;
        }

        $primary = $preferred !== null && $preferred->is_primary && ! $preferred->hasLeft()
            ? $preferred
            : ($current->firstWhere('is_primary', true) ?? $current->first());

        foreach ($current as $contact) {
            $shouldBe = $contact->id === $primary->id;

            if ($contact->is_primary !== $shouldBe) {
                $contact->is_primary = $shouldBe;
                $contact->save();
            }
        }
    }

    private static function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
