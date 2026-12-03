<?php

namespace App\Data\ServiceDetails;

use App\Enums\EmailProvider;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapName(SnakeCaseMapper::class)]
class EmailDetails extends ServiceDetails
{
    public const TRACKED = ['mailbox_count'];

    public function __construct(
        public ?string $provider = null,
        public ?int $mailboxCount = null,
        public ?int $storageGb = null,
        public ?string $adminConsoleUrl = null,
    ) {}

    public static function inputRules(): array
    {
        return [
            'provider' => ['nullable', Rule::enum(EmailProvider::class)],
            'mailbox_count' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'storage_gb' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'admin_console_url' => ['nullable', 'url', 'max:500'],
        ];
    }

    public static function fields(): array
    {
        return [
            ['key' => 'provider', 'label' => 'Provider', 'type' => 'select', 'options' => array_map(
                fn (EmailProvider $provider): array => ['value' => $provider->value, 'label' => $provider->label()],
                EmailProvider::cases(),
            )],
            ['key' => 'mailbox_count', 'label' => 'Mailboxes', 'type' => 'number'],
            ['key' => 'storage_gb', 'label' => 'Storage (GB)', 'type' => 'number'],
            ['key' => 'admin_console_url', 'label' => 'Admin console', 'type' => 'url'],
        ];
    }
}
