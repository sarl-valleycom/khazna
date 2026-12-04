<?php

namespace App\Actions\Dues;

use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Enums\Language;
use App\Models\Client;
use App\Models\Contact;
use App\Models\Due;
use App\Models\DueReminder;
use App\Models\Setting;
use App\Models\User;
use App\Support\Money;
use App\Support\Phone;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BuildDueReminder
{
    /**
     * Fill the reminder template for a due, log it, and return the wa.me link.
     * The browser opens the link; nothing is sent from the server.
     *
     * A caller with its own messages (renewals) passes the template for the recipient's
     * language and extra variables; otherwise the payment reminder template is used.
     *
     * @param  (Closure(Language|null): string)|null  $templateFor
     * @param  array<string, string>  $variables  Extra `{name}` => value pairs.
     * @return array{url: string, message: string}
     */
    public function handle(User $actor, Due $due, ?Closure $templateFor = null, array $variables = []): array
    {
        // The caller may have loaded a slim client (id, name); the reminder needs its phone and language.
        $due->load(['client', 'contract']);

        $client = $due->client;
        $recipient = $client === null ? null : $this->recipient($client);
        $phone = $recipient['phone'] ?? null;

        if ($client === null || $phone === null) {
            throw ValidationException::withMessages([
                'phone' => __('This client has no mobile number, so no WhatsApp reminder can be prepared.'),
            ]);
        }

        $template = $templateFor !== null ? trim($templateFor($recipient['language'] ?? null)) : trim((string) Setting::current(Setting::REMINDER_TEMPLATE, ''));

        if ($template === '') {
            $template = (string) config('khazna.reminder_template');
        }

        $symbol = (string) Setting::current(Setting::CURRENCY_LABEL, (string) config('khazna.currency_symbol'));

        $message = strtr($template, [
            '{client}' => $client->name,
            '{amount}' => Money::fromCents($due->remainingCents(), 'DZD', $symbol)->format(),
            '{contract}' => $this->subject($due),
            '{date}' => $due->due_on?->format('d M Y') ?? '',
            ...$variables,
        ]);

        DB::transaction(function () use ($due, $actor, $template, $message, $phone): void {
            $reminder = DueReminder::query()->create([
                'due_id' => $due->id,
                'user_id' => $actor->id,
                'channel' => 'whatsapp',
                'template' => $template,
                'message' => $message,
                'phone' => $phone,
            ]);

            app(TimelineWriter::class)->record(ClientEventType::ReminderSent, $due->client_id, $reminder, [
                'channel' => 'WhatsApp',
                'due_on' => $due->due_on?->toDateString(),
                'amount_cents' => $due->remainingCents(),
            ], actor: $actor);
        });

        return [
            'url' => 'https://wa.me/'.$phone.'?text='.rawurlencode($message),
            'message' => $message,
        ];
    }

    /**
     * Who a payment reminder goes to: the billing contact on WhatsApp, then any billing
     * contact, then the primary contact, then the client's main line. The message is in
     * that contact's language, else the client's.
     *
     * @return array{phone: string|null, language: Language|null}
     */
    private function recipient(Client $client): array
    {
        $contacts = Contact::query()
            ->where('client_id', $client->id)
            ->current()
            ->whereNotNull('phone')
            ->orderByDesc('is_billing')
            ->orderByDesc('phone_is_whatsapp')
            ->orderByDesc('is_primary')
            ->orderBy('id')
            ->get();

        // Only a mobile can be on WhatsApp: a landline is skipped, so no link goes nowhere.
        $preferred = $contacts->first(fn (Contact $contact): bool => ($contact->is_billing || $contact->is_primary) && Phone::isMobile($contact->phone));

        if ($preferred !== null) {
            return ['phone' => Phone::normalize($preferred->phone), 'language' => $preferred->preferred_language ?? $client->preferred_language];
        }

        return ['phone' => Phone::isMobile($client->phone) ? Phone::normalize($client->phone) : null, 'language' => $client->preferred_language];
    }

    private function subject(Due $due): string
    {
        if ($due->description !== null && $due->description !== '') {
            return $due->description;
        }

        return $due->contract !== null ? $due->contract->type->label() : $due->kind->label();
    }
}
