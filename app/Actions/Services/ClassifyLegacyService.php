<?php

namespace App\Actions\Services;

use App\Actions\Contracts\SaveContractLines;
use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Enums\ContractStatus;
use App\Enums\ServiceStatus;
use App\Models\Client;
use App\Models\ContractItem;
use App\Models\Service;
use App\Models\ServiceType;
use App\Models\User;
use App\Support\AlgerianDate;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Says what a service brought over from an old contract really is (LEG-02): its catalog type,
 * kind, name and domain or identifier. A contract that paid for several things is split
 * (LEG-03): the legacy service becomes the first part and each other part a new service with
 * its own line, and the parts must add up to the contract's line, so no amount changes.
 */
class ClassifyLegacyService
{
    public function __construct(
        private readonly TimelineWriter $timeline,
        private readonly CreateService $create,
        private readonly SaveContractLines $lines,
    ) {}

    /**
     * @param  list<array{service_type_id: int, name: string|null, target: string|null, amount_cents?: int|null}>  $parts  One part, or several to split.
     */
    public function handle(User $actor, Service $service, array $parts, string $errorKey = 'rows'): Service
    {
        return DB::transaction(function () use ($actor, $service, $parts, $errorKey): Service {
            $service = Service::query()->with(['client', 'serviceType'])->lockForUpdate()->findOrFail($service->id);

            if (! $service->is_legacy) {
                throw ValidationException::withMessages([$errorKey => __(':name is already classified.', ['name' => $service->name])]);
            }

            $client = $service->clientOrFail();
            $types = ServiceType::query()->whereKey(array_column($parts, 'service_type_id'))->where('active', true)->get()->keyBy('id');
            $resolved = [];

            foreach ($parts as $index => $part) {
                $type = $types->get($part['service_type_id']);

                if ($type === null) {
                    throw ValidationException::withMessages(["{$errorKey}.parts.{$index}.service_type_id" => __('Choose a product from the catalog.')]);
                }

                $resolved[] = ['type' => $type, 'part' => $part];
            }

            $item = count($resolved) > 1 ? $this->checkSplit($service, $parts, $errorKey) : null;
            $first = $resolved[0];
            $this->classify($actor, $service, $client, $first['type'], $first['part'], "{$errorKey}.parts.0");

            if ($item !== null) {
                $this->split($actor, $service, $client, $item, (int) ($first['part']['amount_cents'] ?? 0), array_slice($resolved, 1), $errorKey);
            }

            return $service;
        });
    }

    /** @param  array{service_type_id: int, name: string|null, target: string|null, amount_cents?: int|null}  $part */
    private function classify(User $actor, Service $service, Client $client, ServiceType $type, array $part, string $errorKey): void
    {
        [$hostname, $identifier] = $this->target($type, $part['target'] ?? null, $errorKey);
        $name = trim((string) ($part['name'] ?? ''));
        $before = ['type' => $service->serviceType->name ?? '', 'name' => $service->name, 'hostname' => $service->hostname, 'identifier' => $service->identifier];

        $service->update([
            'service_type_id' => $type->id,
            'kind' => $type->kind,
            'name' => $name !== '' ? $name : self::defaultName($type, $hostname, $client->name),
            'hostname' => $hostname,
            'identifier' => $identifier,
            'details' => null,
            'is_legacy' => false,
            'description' => null,
        ]);

        $after = ['type' => $type->name, 'name' => $service->name, 'hostname' => $hostname, 'identifier' => $identifier];
        $changes = [];

        foreach ($after as $field => $value) {
            if ($before[$field] !== $value) {
                $changes[$field] = [$before[$field], $value];
            }
        }

        $this->timeline->record(ClientEventType::ServiceChanged, $service->client_id, $service, [
            'name' => $service->name,
            'changes' => $changes,
            'classified' => true,
        ], serviceId: $service->id, actor: $actor);
    }

    /**
     * @param  list<array{service_type_id: int, name: string|null, target: string|null, amount_cents?: int|null}>  $parts
     */
    private function checkSplit(Service $service, array $parts, string $errorKey): ContractItem
    {
        if ($service->status !== ServiceStatus::Active) {
            throw ValidationException::withMessages([$errorKey => __('Only a running subscription can be split. Classify :name as one service.', ['name' => $service->name])]);
        }

        $items = ContractItem::query()
            ->where('service_id', $service->id)
            ->current()
            ->whereHas('contract', fn ($query) => $query->whereIn('status', [ContractStatus::Active->value, ContractStatus::Paused->value]))
            ->lockForUpdate()
            ->get();

        if ($items->count() !== 1) {
            throw ValidationException::withMessages([$errorKey => __(':name is not billed by exactly one running contract line, so it cannot be split here.', ['name' => $service->name])]);
        }

        $item = $items->sole();
        $total = array_sum(array_map(fn (array $part): int => (int) ($part['amount_cents'] ?? 0), $parts));

        foreach ($parts as $index => $part) {
            if ((int) ($part['amount_cents'] ?? 0) <= 0) {
                throw ValidationException::withMessages(["{$errorKey}.parts.{$index}.amount_cents" => __('Give each part its share of the amount.')]);
            }
        }

        if ($total !== $item->amount_cents) {
            throw ValidationException::withMessages([$errorKey => __('The parts add up to :total, but the contract line is :amount. They must be equal.', [
                'total' => Money::fromCents($total)->format(),
                'amount' => Money::fromCents($item->amount_cents)->format(),
            ])]);
        }

        return $item;
    }

    /**
     * @param  list<array{type: ServiceType, part: array{service_type_id: int, name: string|null, target: string|null, amount_cents?: int|null}}>  $others
     */
    private function split(User $actor, Service $service, Client $client, ContractItem $item, int $firstAmount, array $others, string $errorKey): void
    {
        $contract = $item->contract()->lockForUpdate()->firstOrFail();
        $since = $service->activated_on !== null && $service->activated_on->lte(AlgerianDate::today()) ? $service->activated_on->toDateString() : null;
        $lines = $contract->items()->current()->get()->map(fn (ContractItem $line): array => $line->id === $item->id
            ? ['id' => $line->id, 'service_id' => $service->id, 'description' => $service->name, 'quantity' => 1, 'unit_amount_cents' => $firstAmount]
            : ['id' => $line->id, 'service_id' => $line->service_id, 'description' => $line->description, 'quantity' => $line->quantity, 'unit_amount_cents' => $line->unit_amount_cents])
            ->all();

        foreach ($others as $index => ['type' => $type, 'part' => $part]) {
            [$hostname, $identifier] = $this->target($type, $part['target'] ?? null, "{$errorKey}.parts.".($index + 1));
            $name = trim((string) ($part['name'] ?? ''));

            $created = $this->create->handle($actor, $client, $type, [
                'name' => $name !== '' ? $name : self::defaultName($type, $hostname, $client->name),
                'hostname' => $hostname,
                'identifier' => $identifier,
            ], ServiceStatus::Active, $since, eventPayload: ['split_from' => $service->name]);

            $lines[] = ['service_id' => $created->id, 'description' => $created->name, 'quantity' => 1, 'unit_amount_cents' => (int) ($part['amount_cents'] ?? 0)];
        }

        $amended = $this->lines->handle($contract, array_values($lines), $actor);

        if ($amended !== null) {
            $this->timeline->record(ClientEventType::ContractAmended, $contract->client_id, $contract, [
                'lines' => $amended['lines'],
            ], serviceId: $service->id, actor: $actor);
        }
    }

    /** "Email – example.dz" when there is a domain, otherwise "Android app – Client" (the form prefills the same). */
    public static function defaultName(ServiceType $type, ?string $hostname, string $clientName): string
    {
        return $hostname !== null ? $type->kind->label().' – '.$hostname : $type->name.' – '.$clientName;
    }

    /** @return array{0: string|null, 1: string|null} [hostname, identifier] */
    private function target(ServiceType $type, ?string $target, string $errorKey): array
    {
        try {
            return $type->kind->usesHostname()
                ? [ServiceAttributes::hostname($target, $type->kind), null]
                : [null, ServiceAttributes::identifier($target, $type->kind)];
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(["{$errorKey}.target" => collect($exception->errors())->flatten()->first()]);
        }
    }
}
