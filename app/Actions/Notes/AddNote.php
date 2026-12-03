<?php

namespace App\Actions\Notes;

use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Enums\NoteKind;
use App\Models\Client;
use App\Models\Note;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AddNote
{
    public function __construct(private readonly TimelineWriter $timeline) {}

    /** A note on a service (a runbook: "how this server is set up") is on its client's timeline too. */
    public function handle(User $actor, Client $client, NoteKind $kind, string $body, bool $pinned = false, ?Service $service = null): Note
    {
        return DB::transaction(function () use ($actor, $client, $kind, $body, $pinned, $service): Note {
            $note = Note::query()->create([
                'client_id' => $client->id,
                'service_id' => $service?->id,
                'kind' => $kind,
                'body' => trim($body),
                // A warning is always on show: that is what makes it a warning.
                'pinned' => $pinned || $kind === NoteKind::Warning,
                'author_id' => $actor->id,
            ]);

            $this->timeline->record(match ($kind) {
                NoteKind::Decision => ClientEventType::DecisionRecorded,
                NoteKind::Warning => ClientEventType::WarningAdded,
                default => ClientEventType::NoteAdded,
            }, $client, $note, array_filter([
                'excerpt' => self::excerpt($note->body),
                'service' => $service?->name,
                'runbook' => $kind === NoteKind::Runbook ? true : null,
            ], fn (mixed $value): bool => $value !== null), serviceId: $service?->id, actor: $actor);

            return $note;
        });
    }

    public static function excerpt(string $body): string
    {
        return Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($body)) ?? ''), 160);
    }
}
