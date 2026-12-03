<?php

namespace App\Http\Controllers\Services;

use App\Actions\Attachments\StoreAttachment;
use App\Actions\Notes\AddNote;
use App\Enums\AttachmentKind;
use App\Enums\NoteKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attachments\AttachmentRequest;
use App\Models\Service;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/** Notes, runbooks and files kept on a service's page. They are the client's too. */
class ServiceNoteController extends Controller
{
    public function store(Request $request, Service $service, AddNote $add): RedirectResponse
    {
        $this->authorize('view', $service);
        $service->loadMissing('client');
        $this->authorize('annotate', $service->client);

        $validated = $request->validate([
            'kind' => ['required', Rule::enum(NoteKind::class)],
            'body' => ['required', 'string', 'max:20000'],
            'pinned' => ['sometimes', 'boolean'],
        ]);

        $add->handle(
            $this->actor($request),
            $service->clientOrFail(),
            NoteKind::from($validated['kind']),
            $validated['body'],
            (bool) ($validated['pinned'] ?? false),
            $service,
        );

        return back(303)->with('success', __('Saved.'));
    }

    public function attach(AttachmentRequest $request, Service $service, StoreAttachment $store): RedirectResponse
    {
        $this->authorize('view', $service);
        $service->loadMissing('client');
        $actor = $this->actor($request);
        abort_unless($actor->can('update', $service) || $actor->can('update', $service->client), 403);

        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);

        $store->handle($actor, $service->clientOrFail(), $file, AttachmentKind::from((string) $request->validated('kind')), $service);

        return back(303)->with('success', __('File added.'));
    }
}
