<?php

namespace App\Http\Controllers\Clients;

use App\Actions\Notes\AddNote;
use App\Actions\Notes\DeleteNote;
use App\Actions\Notes\UpdateNote;
use App\Enums\NoteKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Notes\NoteRequest;
use App\Models\Client;
use App\Models\Note;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ClientNoteController extends Controller
{
    public function store(NoteRequest $request, Client $client, AddNote $add): RedirectResponse
    {
        $this->authorize('annotate', $client);

        $validated = $request->validated();
        $add->handle(
            $this->actor($request),
            $client,
            NoteKind::from($validated['kind']),
            $validated['body'],
            (bool) ($validated['pinned'] ?? false),
        );

        return back(303)->with('success', __('Saved.'));
    }

    public function update(NoteRequest $request, Note $note, UpdateNote $update): RedirectResponse
    {
        $this->authorize('update', $note);

        $validated = $request->validated();
        $update->handle($note, $validated['body'], (bool) ($validated['pinned'] ?? $note->pinned));

        return back(303)->with('success', __('Note updated.'));
    }

    public function destroy(Request $request, Note $note, DeleteNote $delete): RedirectResponse
    {
        $this->authorize('delete', $note);

        $delete->handle($this->actor($request), $note);

        return back(303)->with('success', __('Note removed.'));
    }
}
