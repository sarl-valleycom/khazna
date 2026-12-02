<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A warning shows as a banner on the client page; a decision is a key moment. */
#[TypeScript]
enum NoteKind: string
{
    case Note = 'note';
    case Decision = 'decision';
    case Warning = 'warning';
    case Runbook = 'runbook';

    public function label(): string
    {
        return match ($this) {
            self::Note => 'Note',
            self::Decision => 'Decision',
            self::Warning => 'Warning',
            self::Runbook => 'Runbook',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
