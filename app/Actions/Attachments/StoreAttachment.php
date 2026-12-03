<?php

namespace App\Actions\Attachments;

use App\Actions\Timeline\TimelineWriter;
use App\Enums\AttachmentKind;
use App\Enums\ClientEventType;
use App\Models\Attachment;
use App\Models\Client;
use App\Models\Service;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Stores a file on the private disk under a random name. The original name is kept for
 * display and download only; it never becomes part of a path.
 */
class StoreAttachment
{
    public function __construct(private readonly TimelineWriter $timeline) {}

    /** @param  Service|null  $service  A file kept on a service's page rather than the client's. */
    public function handle(User $actor, Client $client, UploadedFile $file, AttachmentKind $kind, ?Service $service = null): Attachment
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: ($file->extension() ?: 'bin'));
        $path = $file->storeAs('attachments/'.now()->format('Y/m'), Str::random(40).'.'.$extension, Attachment::DISK);

        if ($path === false) {
            throw new \RuntimeException('The file could not be stored.');
        }

        try {
            return DB::transaction(function () use ($actor, $client, $file, $kind, $path, $service): Attachment {
                $owner = $service ?? $client;
                $attachment = Attachment::query()->create([
                    'client_id' => $client->id,
                    'attachable_type' => $owner->getMorphClass(),
                    'attachable_id' => $owner->getKey(),
                    'kind' => $kind,
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'path' => $path,
                    'mime' => (string) ($file->getMimeType() ?? 'application/octet-stream'),
                    'size_bytes' => (int) $file->getSize(),
                    'uploaded_by' => $actor->id,
                ]);

                $this->timeline->record(ClientEventType::FileAttached, $client, $attachment, [
                    'name' => $attachment->original_name,
                    'kind' => $kind->value,
                ], serviceId: $service?->id, actor: $actor);

                return $attachment;
            });
        } catch (Throwable $exception) {
            Storage::disk(Attachment::DISK)->delete($path);

            throw $exception;
        }
    }
}
