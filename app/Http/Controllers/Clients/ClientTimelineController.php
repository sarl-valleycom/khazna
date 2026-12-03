<?php

namespace App\Http\Controllers\Clients;

use App\Actions\Timeline\PinEvent;
use App\Actions\Timeline\RedactEvent;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\ClientEvent;
use App\Queries\ClientTimelineQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ClientTimelineController extends Controller
{
    /** One page of the timeline, as JSON, for the timeline tab's "load more". */
    public function index(Request $request, Client $client, ClientTimelineQuery $timeline): JsonResponse
    {
        $this->authorize('view', $client);

        $categories = $request->query('categories');
        $cursor = $request->query('cursor');
        $search = $request->query('q');
        $service = $request->query('service');

        return response()->json($timeline->page(
            $this->actor($request),
            $client,
            [
                'categories' => is_array($categories) ? array_values(array_filter($categories, 'is_string')) : [],
                'key' => $request->boolean('key'),
                'q' => is_string($search) ? $search : '',
                'service' => is_string($service) && ctype_digit($service) ? (int) $service : null,
            ],
            is_string($cursor) ? $cursor : null,
        ));
    }

    public function pin(Request $request, ClientEvent $event, PinEvent $pin): RedirectResponse
    {
        $this->authorize('moderateTimeline', Client::class);
        $this->authorizeEvent($request, $event);

        $pin->handle($event, $request->boolean('pinned'));

        return back(303);
    }

    public function redact(Request $request, ClientEvent $event, RedactEvent $redact): RedirectResponse
    {
        $this->authorize('moderateTimeline', Client::class);
        $this->authorizeEvent($request, $event);

        $validated = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        $redact->handle($this->actor($request), $event, $validated['reason']);

        return back(303)->with('success', __('The entry was removed from the timeline.'));
    }

    /** The moderator must be able to see the event itself, too. */
    private function authorizeEvent(Request $request, ClientEvent $event): void
    {
        abort_unless($event->audience->visibleTo($this->actor($request)), 404);
    }
}
