<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * What a user may do. Roles map to capabilities in one place (Role::capabilities()), and
 * policies, gates and the sidebar ask for capabilities, never for roles. Adding a role is
 * then one list, and a role can never inherit access just because a policy said "true".
 */
#[TypeScript]
enum Capability: string
{
    // Relationship
    case ClientsView = 'clients.view';
    /** Create, edit and delete clients, and manage their contacts, tags and files. */
    case ClientsManage = 'clients.manage';
    case ClientsImport = 'clients.import';
    /** NIF, NIS, RC, AI and RIB. */
    case ClientsLegal = 'clients.legal';
    /** Notes, interactions, follow-ups and past events on a client's timeline. */
    case NotesManage = 'notes.manage';

    // Billing
    /** Contracts, dues, payments, balances and every amount, including billing events on the timeline. */
    case BillingView = 'billing.view';
    /** Reverse payments, record payments made before Khazna, see records of deleted clients. */
    case BillingManage = 'billing.manage';
    /** Recurring costs, suppliers and categories. */
    case CostsManage = 'costs.manage';

    // Money
    /** Accounts, ledger, transfers, manual entries, reconciliation, forecast and reports. */
    case MoneyView = 'money.view';
    /** Create and edit money accounts. */
    case MoneyAdmin = 'money.admin';

    // Team
    case AttendanceView = 'attendance.view';
    /** Employees, attendance changes and attendance codes. */
    case TeamManage = 'team.manage';

    // Administration
    case UsersManage = 'users.manage';
    case OfficesManage = 'offices.manage';
    case SettingsManage = 'settings.manage';
    case AuditView = 'audit.view';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
