<?php

namespace App\Actions\Notes;

use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Enums\NoteKind;
use App\Models\Client;
use App\Models\Note;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AddNote
{
    public function __construct(private readonly TimelineWriter $timeline) {}

    public function handle(User $actor, Client $client, NoteKind $kind, string $body, bool $pinned = false): Note
    {
        return DB::transaction(function () use ($actor, $client, $kind, $body, $pinned): Note {
            $note = Note::query()->create([
                'client_id' => $client->id,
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
            }, $client, $note, ['excerpt' => self::excerpt($note->body)], actor: $actor);

            return $note;
        });
    }

    public static function excerpt(string $body): string
    {
        return Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($body)) ?? ''), 160);
    }
}
