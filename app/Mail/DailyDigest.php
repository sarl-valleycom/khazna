<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The morning email (NTF-04): one section per kind of notification, each line linking into
 * Khazna. Built from the person's own notifications, so it says only what they may see.
 */
class DailyDigest extends Mailable
{
    /**
     * @param  list<array{title: string, lines: list<array{title: string, body: string|null, url: string}>}>  $sections
     */
    public function __construct(
        public readonly User $user,
        public readonly array $sections,
    ) {}

    public function envelope(): Envelope
    {
        $count = array_sum(array_map(fn (array $section): int => count($section['lines']), $this->sections));

        return new Envelope(subject: trans_choice('{1} Khazna: one thing for today|[2,*] Khazna: :count things for today', $count));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.digest', with: [
            'name' => $this->user->name,
            'sections' => $this->sections,
        ]);
    }
}
