<?php

namespace App\Http\Controllers\Clients;

use App\Actions\Interactions\CompleteFollowUp;
use App\Actions\Interactions\LogInteraction;
use App\Data\InteractionData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Interactions\InteractionRequest;
use App\Models\Client;
use App\Models\Interaction;
use App\Models\User;
use App\Support\AlgerianDate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClientInteractionController extends Controller
{
    public function store(InteractionRequest $request, Client $client, LogInteraction $log): RedirectResponse
    {
        $this->authorize('annotate', $client);

        $log->handle($this->actor($request), $client, $request->validated());

        return back(303)->with('success', __('Interaction logged.'));
    }

    /** Follow-ups: one's own by default; the owner can look at anyone's. */
    public function followUps(Request $request): Response
    {
        $actor = $this->actor($request);
        abort_unless($actor->can('annotate', Client::class), 403);

        $person = $request->integer('user');
        $everyone = $actor->isOwner() && $request->query('user') === 'all';
        $userId = $actor->isOwner() && $person > 0 ? $person : $actor->id;
        $today = AlgerianDate::todayString();

        $open = Interaction::query()
            ->openFollowUps()
            ->whereHas('client')
            ->when(! $everyone, fn (Builder $query) => $query->where('follow_up_user_id', $userId))
            ->with(['client:id,name', 'contact:id,name', 'followUpUser:id,name'])
            ->orderBy('follow_up_on')
            ->orderBy('id')
            ->limit(500)
            ->get();

        $data = fn ($items): array => $items->map(fn (Interaction $interaction): InteractionData => InteractionData::fromInteraction($interaction))->values()->all();

        return Inertia::render('followUps/Index', [
            'overdue' => $data($open->filter(fn (Interaction $i): bool => (string) $i->follow_up_on?->toDateString() < $today)),
            'today' => $data($open->filter(fn (Interaction $i): bool => $i->follow_up_on?->toDateString() === $today)),
            'upcoming' => $data($open->filter(fn (Interaction $i): bool => (string) $i->follow_up_on?->toDateString() > $today)),
            'selectedUser' => $everyone ? 'all' : (string) $userId,
            'users' => $actor->isOwner()
                ? User::query()->where('active', true)->orderBy('name')->get(['id', 'name'])->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name])->all()
                : [],
        ]);
    }

    public function complete(Request $request, Interaction $interaction, CompleteFollowUp $complete): RedirectResponse
    {
        $this->authorize('completeFollowUp', $interaction);

        $complete->handle($this->actor($request), $interaction);

        return back(303)->with('success', __('Follow-up done.'));
    }
}
