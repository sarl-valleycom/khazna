<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * VLT-14: the secrets someone knew in the last 12 months (revealed, added or changed), sent
 * when they lose vault access, so those secrets get changed. Labels and clients only, never a secret.
 */
class VaultOffboardingReport extends Mailable
{
    /**
     * @param  list<array{label: string, kind: string, client: string|null, service: string|null, reveals: int, typed: int, lastKnownAt: string, done: bool}>  $rows
     */
    public function __construct(
        public readonly User $recipient,
        public readonly User $person,
        public readonly array $rows,
        public readonly string $url,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: trans_choice(
            '{1} Khazna vault: :name lost access, one secret to change|[2,*] Khazna vault: :name lost access, :count secrets to change',
            count($this->rows),
            ['name' => $this->person->name],
        ));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.vault-offboarding', with: [
            'name' => $this->recipient->name,
            'person' => $this->person->name,
            'rows' => $this->rows,
            'url' => $this->url,
        ]);
    }
}
