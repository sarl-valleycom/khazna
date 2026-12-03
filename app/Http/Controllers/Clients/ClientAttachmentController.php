<?php

namespace App\Http\Controllers\Clients;

use App\Actions\Attachments\StoreAttachment;
use App\Enums\AttachmentKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attachments\AttachmentRequest;
use App\Models\Attachment;
use App\Models\Client;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ClientAttachmentController extends Controller
{
    public function store(AttachmentRequest $request, Client $client, StoreAttachment $store): RedirectResponse
    {
        $this->authorize('update', $client);

        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);

        $store->handle($this->actor($request), $client, $file, AttachmentKind::from((string) $request->validated('kind')));

        return back(303)->with('success', __('File added.'));
    }

    public function download(Attachment $attachment): StreamedResponse
    {
        $this->authorize('view', $attachment);

        if (! Storage::disk(Attachment::DISK)->exists($attachment->path)) {
            abort(404);
        }

        // The stored type, never the browser's guess: a file cannot turn itself into a page.
        return Storage::disk(Attachment::DISK)->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Attachment $attachment): RedirectResponse
    {
        $this->authorize('delete', $attachment);

        // Soft-deleted: the file stays on disk, so the record and the timeline still make sense.
        $attachment->delete();

        return back(303)->with('success', __('File removed.'));
    }
}
