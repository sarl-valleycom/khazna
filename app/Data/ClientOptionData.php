<?php

namespace App\Data;

use App\Models\Client;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class ClientOptionData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $code,
    ) {}

    public static function fromClient(Client $client): self
    {
        return new self($client->id, $client->name, $client->code);
    }
}
