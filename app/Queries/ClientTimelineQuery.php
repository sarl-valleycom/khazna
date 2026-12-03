<?php

namespace App\Queries;

use App\Data\ClientEventData;
use App\Enums\EventCategory;
use App\Models\Client;
use App\Models\ClientEvent;
use App\Models\Contract;
use App\Models\Due;
use App\Models\Milestone;
use App\Models\Service;
use App\Models\User;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * A client's timeline, newest first, as the viewer may see it: the audience is filtered in
 * SQL, so an event about money never leaves the database for someone who sees no money.
 */
class ClientTimelineQuery
{
    public const PER_PAGE = 50;

    /**
     * @param  array{categories?: list<string>, key?: bool, q?: string, service?: int|null}  $filters
     * @return array{events: list<ClientEventData>, nextCursor: string|null}
     */
    public function page(User $viewer, Client $client, array $filters = [], ?string $cursor = null): array
    {
        /** @var CursorPaginator<int, ClientEvent> $page */
        $page = $this->base($viewer, $client, $filters)
            ->with('actor:id,name')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->cursorPaginate(self::PER_PAGE, ['*'], 'cursor', $cursor);

        $events = collect($page->items());

        return [
            'events' => $this->toData($viewer, $events),
            'nextCursor' => $page->nextCursor()?->encode(),
        ];
    }

    /**
     * Pinned events, shown above the timeline.
     *
     * @return list<ClientEventData>
     */
    public function pinned(User $viewer, Client $client): array
    {
        $events = $this->base($viewer, $client, [])
            ->where('pinned', true)
            ->with('actor:id,name')
            ->orderByDesc('occurred_at')
            ->limit(20)
            ->get();

        return $this->toData($viewer, $events);
    }

    /**
     * The last few key moments, for the client overview.
     *
     * @return list<ClientEventData>
     */
    public function keyMoments(User $viewer, Client $client, int $limit = 8): array
    {
        $events = $this->base($viewer, $client, ['key' => true])
            ->with('actor:id,name')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        return $this->toData($viewer, $events);
    }

    /**
     * @param  array{categories?: list<string>, key?: bool, q?: string, service?: int|null}  $filters
     * @return Builder<ClientEvent>
     */
    private function base(User $viewer, Client $client, array $filters): Builder
    {
        $categories = array_values(array_intersect($filters['categories'] ?? [], EventCategory::values()));
        $search = trim($filters['q'] ?? '');
        $service = $filters['service'] ?? null;

        return ClientEvent::query()
            ->where('client_id', $client->id)
            ->visibleTo($viewer)
            ->when($categories !== [], fn (Builder $query) => $query->whereIn('category', $categories))
            ->when($filters['key'] ?? false, fn (Builder $query) => $query->where('importance', '>=', 3))
            ->when($search !== '', fn (Builder $query) => $query->where('summary', 'like', '%'.addcslashes($search, '\\%_').'%'))
            ->when($service !== null, fn (Builder $query) => $query->where('service_id', $service));
    }

    /**
     * @param  Collection<int, ClientEvent>  $events
     * @return list<ClientEventData>
     */
    private function toData(User $viewer, Collection $events): array
    {
        $canModerate = $viewer->can('moderateTimeline', Client::class);
        $links = $viewer->can('view-billing') ? $this->contractLinks($events) : [];

        // A service event opens its service, unless a contract page says more.
        $canSeeServices = $viewer->can('viewAny', Service::class);

        return array_values($events
            ->map(fn (ClientEvent $event): ClientEventData => ClientEventData::fromEvent(
                $event,
                $canModerate,
                $links[$event->subject_type.':'.$event->subject_id]
                    ?? ($canSeeServices && $event->service_id !== null ? '/services/'.$event->service_id : null),
            ))
            ->all());
    }

    /**
     * The contract page behind each billing event, in one query per subject type.
     *
     * @param  Collection<int, ClientEvent>  $events
     * @return array<string, string>
     */
    private function contractLinks(Collection $events): array
    {
        $links = [];
        $byType = $events->whereNotNull('subject_type')->groupBy('subject_type');

        foreach ($byType as $type => $group) {
            $ids = $group->pluck('subject_id')->unique()->values()->all();

            $contractIds = match ($type) {
                (new Contract)->getMorphClass() => array_combine($ids, $ids),
                (new Due)->getMorphClass() => Due::query()->whereKey($ids)->whereNotNull('contract_id')->pluck('contract_id', 'id')->all(),
                (new Milestone)->getMorphClass() => Milestone::query()->whereKey($ids)->pluck('contract_id', 'id')->all(),
                default => [],
            };

            foreach ($contractIds as $subjectId => $contractId) {
                $links[$type.':'.$subjectId] = '/contracts/'.$contractId;
            }
        }

        return $links;
    }
}
