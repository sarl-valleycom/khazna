<?php

namespace App\Data;

use App\Enums\NoteKind;
use App\Models\Note;
use App\Models\User;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class NoteData extends Data
{
    /**
     * @param  array{update: bool, delete: bool}  $abilities
     */
    public function __construct(
        public int $id,
        public NoteKind $kind,
        public string $kindLabel,
        public string $body,
        public bool $pinned,
        public ?string $authorName,
        public string $createdAt,
        public bool $edited,
        public array $abilities,
    ) {}

    /** Needs the author loaded. */
    public static function fromNote(Note $note, User $viewer): self
    {
        return new self(
            id: $note->id,
            kind: $note->kind,
            kindLabel: $note->kind->label(),
            body: $note->body,
            pinned: $note->pinned,
            authorName: $note->author?->name,
            createdAt: $note->created_at?->toIso8601String() ?? '',
            edited: $note->edited_at !== null,
            abilities: [
                'update' => $viewer->can('update', $note),
                'delete' => $viewer->can('delete', $note),
            ],
        );
    }
}
