<?php

namespace App\Data;

use App\Enums\AttachmentKind;
use App\Models\Attachment;
use App\Models\User;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class AttachmentData extends Data
{
    public function __construct(
        public int $id,
        public AttachmentKind $kind,
        public string $kindLabel,
        public string $name,
        public string $mime,
        public int $sizeBytes,
        public ?string $uploadedBy,
        public string $uploadedAt,
        public bool $canDelete,
    ) {}

    /** Needs the uploader loaded. */
    public static function fromAttachment(Attachment $attachment, User $viewer): self
    {
        return new self(
            id: $attachment->id,
            kind: $attachment->kind,
            kindLabel: $attachment->kind->label(),
            name: $attachment->original_name,
            mime: $attachment->mime,
            sizeBytes: $attachment->size_bytes,
            uploadedBy: $attachment->uploader?->name,
            uploadedAt: $attachment->created_at?->toIso8601String() ?? '',
            canDelete: $viewer->can('delete', $attachment),
        );
    }
}
