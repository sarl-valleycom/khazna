<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum Role: string
{
    case Owner = 'owner';
    case Finance = 'finance';
    case AccountManager = 'account_manager';
    /** Support and developers: clients, their services, people and story, never an amount. */
    case Technical = 'technical';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Finance => 'Finance',
            self::AccountManager => 'Account manager',
            self::Technical => 'Technical',
        };
    }

    /**
     * The one place that says what each role may do.
     *
     * @return list<Capability>
     */
    public function capabilities(): array
    {
        return match ($this) {
            self::Owner => Capability::cases(),
            self::Finance => [
                Capability::ClientsView,
                Capability::ClientsManage,
                Capability::ClientsImport,
                Capability::ClientsLegal,
                Capability::NotesManage,
                Capability::ServicesView,
                Capability::BillingView,
                Capability::BillingManage,
                Capability::CostsManage,
                Capability::MoneyView,
                Capability::AttendanceView,
                Capability::AttendanceEdit,
            ],
            self::AccountManager => [
                Capability::ClientsView,
                Capability::ClientsManage,
                Capability::NotesManage,
                Capability::ServicesView,
                Capability::ServicesCreate,
                Capability::BillingView,
            ],
            self::Technical => [
                Capability::ClientsView,
                Capability::NotesManage,
                Capability::ServicesView,
                Capability::ServicesCreate,
                Capability::ServicesManage,
            ],
        };
    }

    public function has(Capability $capability): bool
    {
        return in_array($capability, $this->capabilities(), true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
