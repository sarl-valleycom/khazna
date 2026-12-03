<?php

namespace App\Support\Deadlines;

use App\Enums\DeadlineKind;
use App\Models\ServiceDeadline;
use App\Support\PaidThrough;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * A provider expiry before the day the client paid through (DL-05): the client paid for a
 * service that stops on its own unless we renew at the provider. Khazna only shows it; who
 * renews and when stays a person's decision (open question 3).
 */
final readonly class Mismatch
{
    public function __construct(
        public ServiceDeadline $deadline,
        public CarbonImmutable $paidThrough,
    ) {}

    /** "Client paid through 1 Jun 2027, but the domain expires at the registrar on 10 Jan 2027". */
    public function message(): string
    {
        $where = match ($this->deadline->kind) {
            DeadlineKind::RegistryExpiry => 'the domain expires at the registrar',
            DeadlineKind::HostingExpiry => 'the hosting plan expires at the host',
            default => 'the provider subscription expires',
        };

        return __('Client paid through :paid, but :where on :date.', [
            'paid' => $this->paidThrough->format('j M Y'),
            'where' => $where,
            'date' => $this->deadline->due_on->format('j M Y'),
        ]);
    }

    /**
     * The mismatches among live services, or among the given ones.
     *
     * @param  list<int>|null  $serviceIds
     * @return Collection<int, self> Soonest expiry first.
     */
    public static function find(?array $serviceIds = null): Collection
    {
        $kinds = array_map(fn (DeadlineKind $kind): string => $kind->value, array_filter(DeadlineKind::cases(), fn (DeadlineKind $kind): bool => $kind->isProviderExpiry()));

        $deadlines = ServiceDeadline::query()
            ->pending()
            ->whereIn('kind', $kinds)
            ->ofLiveServices()
            ->when($serviceIds !== null, fn ($query) => $query->whereIn('service_id', $serviceIds))
            ->with(['service.client:id,name'])
            ->orderBy('due_on')
            ->get();

        if ($deadlines->isEmpty()) {
            return collect();
        }

        $paid = PaidThrough::forServices($deadlines->pluck('service_id')->unique()->values()->all());

        return $deadlines
            ->filter(fn (ServiceDeadline $deadline): bool => isset($paid[$deadline->service_id])
                && $deadline->due_on->toDateString() < $paid[$deadline->service_id]->toDateString())
            ->map(fn (ServiceDeadline $deadline): self => new self($deadline, $paid[$deadline->service_id]))
            ->values();
    }
}
