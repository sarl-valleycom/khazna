<?php

namespace App\Data\ServiceDetails;

use App\Enums\ManagedBy;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapName(SnakeCaseMapper::class)]
class DomainDetails extends ServiceDetails
{
    /** @param  list<string>|null  $nameservers */
    public function __construct(
        public ?string $registrarAccount = null,
        public ?array $nameservers = null,
        public ?string $dnsHost = null,
        public ?string $registeredOn = null,
        public ?bool $privacy = null,
    ) {}

    public static function inputRules(): array
    {
        return [
            'registrar_account' => ['nullable', Rule::enum(ManagedBy::class)],
            'nameservers' => ['nullable', 'array', 'max:13'],
            'nameservers.*' => ['string', 'max:255'],
            'dns_host' => ['nullable', 'string', 'max:255'],
            'registered_on' => ['nullable', 'date_format:Y-m-d'],
            'privacy' => ['nullable', 'boolean'],
        ];
    }

    public static function fields(): array
    {
        return [
            ['key' => 'registrar_account', 'label' => 'Registrar account held by', 'type' => 'select', 'options' => self::ownerOptions(true)],
            ['key' => 'registered_on', 'label' => 'Registered on', 'type' => 'date'],
            ['key' => 'nameservers', 'label' => 'Name servers', 'type' => 'list', 'hint' => 'One per line'],
            ['key' => 'dns_host', 'label' => 'DNS hosted at', 'type' => 'text'],
            ['key' => 'privacy', 'label' => 'WHOIS privacy on', 'type' => 'boolean'],
        ];
    }

    protected static function normalize(array $validated): array
    {
        if (isset($validated['nameservers'])) {
            $validated['nameservers'] = array_values(array_filter(array_map(
                fn (string $server): string => rtrim(mb_strtolower(trim($server)), '.'),
                $validated['nameservers'],
            )));
        }

        return $validated;
    }
}
