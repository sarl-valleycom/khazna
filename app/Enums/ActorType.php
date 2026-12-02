<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Who wrote a timeline event: a person, a scheduled job, or a backfill of older data. */
#[TypeScript]
enum ActorType: string
{
    case User = 'user';
    case System = 'system';
    case Import = 'import';

    public function label(): string
    {
        return match ($this) {
            self::User => 'User',
            self::System => 'Khazna',
            self::Import => 'Imported',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
