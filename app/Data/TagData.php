<?php

namespace App\Data;

use App\Models\Tag;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class TagData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public string $color,
    ) {}

    public static function fromTag(Tag $tag): self
    {
        return new self($tag->id, $tag->name, $tag->color);
    }
}
