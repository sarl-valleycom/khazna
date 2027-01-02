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

    // Services
    /** Every client's services, their status, details and history, without amounts. */
    case ServicesView = 'services.view';
    /** Add a service to a client. */
    case ServicesCreate = 'services.create';
    /** Edit services, move them through their statuses and assign them. */
    case ServicesManage = 'services.manage';
    /** The service catalog and the classification of services brought over from old contracts. */
    case CatalogManage = 'catalog.manage';

    // Billing
    /** Contracts, dues, payments, balances and every amount, including billing events on the timeline. */
    case BillingView = 'billing.view';
    /** Reverse payments, record payments made before Khazna, see records of deleted clients. */
    case BillingManage = 'billing.manage';
    /** Recurring costs, suppliers and categories. */
    case CostsManage = 'costs.manage';

    // Money
    /** Accounts, ledger, transfers, manual entries, reconciliation and reports. */
    case MoneyView = 'money.view';
    /** The cash forecast: what the company expects to receive and pay. */
    case ForecastView = 'forecast.view';
    /** Create and edit money accounts. */
    case MoneyAdmin = 'money.admin';

    // Team
    case AttendanceView = 'attendance.view';
    /** Edit recorded sessions. Not add, approve or delete one, nor check someone out. */
    case AttendanceEdit = 'attendance.edit';
    /** Employees, every other attendance change, and attendance codes. */
    case TeamManage = 'team.manage';

    // Insights
    /** What services cost us: supplier lines linked to services, and later margins. */
    case InsightsMargin = 'insights.margin';

    // Vault (08)
    /** Client credentials: see them, add, edit, remove, and reveal a secret after 2FA and a password confirmation. */
    case VaultUse = 'vault.use';
    /** The vault access log and the offboarding reports. */
    case VaultAudit = 'vault.audit';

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
