<?php

namespace App\Queries;

use App\Data\ServiceFiltersData;
use App\Enums\ServiceStatus;
use App\Models\Client;
use App\Models\Service;
use App\Models\User;
use App\Support\Hostname;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/** Services across all clients (SVC-07). The Excel export walks the same builder. */
class ServiceIndexQuery
{
    /** @return LengthAwarePaginator<int, Service> */
    public function handle(User $viewer, ServiceFiltersData $filters): LengthAwarePaginator
    {
        return $this->query($viewer, $filters)
            ->with(['client:id,name', 'assignee:id,name', 'supplier:id,name'])
            ->paginate($filters->perPage)
            ->withQueryString();
    }

    /** @return Builder<Service> */
    public function query(User $viewer, ServiceFiltersData $filters): Builder
    {
        $query = Service::query()->select('services.*')->visibleTo($viewer);

        match ($filters->status) {
            'live' => $query->whereIn('services.status', ServiceStatus::liveValues()),
            '' => null,
            default => $query->where('services.status', $filters->status),
        };

        if ($filters->kind !== '') {
            $query->where('services.kind', $filters->kind);
        }

        match (true) {
            $filters->assigned === 'me' => $query->where('services.assigned_to', $viewer->id),
            $filters->assigned === 'none' => $query->whereNull('services.assigned_to'),
            $filters->assigned !== '' => $query->where('services.assigned_to', (int) $filters->assigned),
            default => null,
        };

        if ($filters->supplier !== null) {
            $query->where('services.supplier_id', $filters->supplier);
        }

        if ($filters->managedBy !== '') {
            $query->where('services.managed_by', $filters->managedBy);
        }

        if ($filters->legacy) {
            $query->where('services.is_legacy', true);
        }

        if ($filters->q !== '') {
            self::search($query, $filters->q);
        }

        $direction = $filters->direction === 'desc' ? 'desc' : 'asc';

        match ($filters->sort) {
            'client' => $query->orderBy(
                Client::query()->select('name')->whereColumn('clients.id', 'services.client_id')->limit(1),
                $direction,
            ),
            'reference' => $query->orderBy('services.id', $direction),
            'status', 'kind' => $query->orderBy('services.'.$filters->sort, $direction),
            default => $query->orderBy('services.name', $direction),
        };

        return $query->orderBy('services.id');
    }

    /**
     * Name, reference, domain, identifier or client name. A domain is matched as stored, so
     * "https://www.Example.dz" finds example.dz.
     *
     * @param  Builder<Service>  $query
     */
    public static function search(Builder $query, string $q): void
    {
        $term = '%'.addcslashes($q, '\\%_').'%';
        $host = Hostname::normalize($q);
        $hostTerm = $host === null ? $term : '%'.addcslashes($host, '\\%_').'%';

        $query->where(function (Builder $query) use ($term, $hostTerm): void {
            $query->where('services.name', 'like', $term)
                ->orWhere('services.reference', 'like', $term)
                ->orWhere('services.hostname', 'like', $hostTerm)
                ->orWhere('services.identifier', 'like', $term)
                ->orWhereHas('client', fn (Builder $client) => $client->where('name', 'like', $term)->orWhere('code', 'like', $term));
        });
    }
}
