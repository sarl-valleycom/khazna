<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum AttachmentKind: string
{
    case ContractScan = 'contract_scan';
    case Spec = 'spec';
    case Design = 'design';
    case Screenshot = 'screenshot';
    case Document = 'document';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::ContractScan => 'Signed contract',
            self::Spec => 'Specification',
            self::Design => 'Design',
            self::Screenshot => 'Screenshot',
            self::Document => 'Document',
            self::Other => 'Other',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
