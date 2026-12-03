# Target architecture

The reference for phases 05 to 11. Phase files say when each part is built; this file says what the whole looks like, so that each phase fits the next one.

---

## 1. Modules

| Module | Holds | Status |
|---|---|---|
| **Relationship** | Clients, contacts, tags, files, notes, interactions, the client timeline | Clients exist. The rest is new (05) |
| **Services** | Service catalog, services, status history, technical deadlines, monitors, releases | New (06, 07, 09) |
| **Billing** | Contracts, contract items, dues, milestones, reminders, renewal follow-up, documents (invoices) | Exists. Items (06), renewal state (07) and documents (11) are new |
| **Money** | Accounts, ledger, payments, transfers, reconciliation, forecast | Exists. Only the "History" account type is new (05) |
| **Operations** | Tickets, comments, time entries, maintenance plans | New (09) |
| **Vault** | Credentials and their access log | New (08) |
| **Growth** | Opportunities, health score, metric snapshots | New (10) |
| **Team** | Employees, payroll, attendance | Exists. Unchanged |

Modules talk through Actions and through the timeline. A module never writes another module's tables directly: ending a service calls the Billing action that cancels a contract, it does not update `contracts` itself.

---

## 2. Entity model

```mermaid
erDiagram
    CLIENT ||--o{ CONTACT : employs
    CLIENT ||--o{ SERVICE : uses
    CLIENT ||--o{ CONTRACT : "pays through"
    CLIENT ||--o{ CLIENT_EVENT : "history"
    CLIENT ||--o{ INTERACTION : "talks with us"
    CLIENT ||--o{ NOTE : "notes"
    CLIENT ||--o{ TICKET : "asks"
    CLIENT ||--o{ OPPORTUNITY : "could buy"
    CLIENT |o--o{ CLIENT : "parent of"
    SERVICE_TYPE ||--o{ SERVICE : "catalog entry"
    SUPPLIER |o--o{ SERVICE : "provides"
    SERVICE ||--o{ CONTRACT_ITEM : "billed by"
    CONTRACT ||--|{ CONTRACT_ITEM : "lines"
    CONTRACT ||--o{ DUE : generates
    DUE ||--o{ PAYMENT : "settled by"
    PAYMENT ||--|| ACCOUNT_ENTRY : "one ledger entry"
    SERVICE ||--o{ SERVICE_STATUS_CHANGE : "status history"
    SERVICE ||--o{ SERVICE_DEADLINE : "expires"
    SERVICE ||--o{ MONITOR : "checked by"
    SERVICE ||--o{ RELEASE : "versions"
    SERVICE ||--o{ CREDENTIAL : "accessed with"
    SERVICE ||--o{ TICKET : "concerns"
    TICKET ||--o{ TIME_ENTRY : "work"
    TICKET ||--o{ TICKET_COMMENT : "thread"
```

Three ideas carry the model:

1. **Service ≠ contract.** A service is the thing we run. A contract is a payment schedule. Contract items join them, many to many over time.
2. **The money engine does not change.** Dues are still generated from `contracts.amount_cents`. That amount is now the sum of the contract's current items.
3. **The timeline is written, not computed.** Every action appends one `client_events` row. The client page reads one indexed table.

---

## 3. Tables

Types: `id` and foreign keys are `bigint unsigned`. Money is `bigint` centimes with a `_cents` suffix. `DATE` columns are Algiers dates. Every table has `created_at` and `updated_at` unless noted. "Soft" means soft deletes.

### 3.1 Changed tables

**`clients`** (05)

| Column | Type | Notes |
|---|---|---|
| `code` | varchar(12), unique | `C-0001`. Backfilled in id order. Used in messages, file names and invoices |
| `kind` | varchar(12) | `company` or `individual`. Default `company` |
| `legal_name` | varchar, nullable | Raison sociale, when it differs from the trade name |
| `lifecycle` | varchar(12) | `prospect`, `active`, `former`. Stored for filtering, computed by `RefreshClientLifecycle` (section 4.2) |
| `client_since` | date, nullable | When the relationship began, often before Khazna |
| `client_since_precision` | varchar(8), nullable | `day`, `month` or `year` |
| `source` | varchar(20), nullable | `referral`, `crm`, `website`, `social`, `walk_in`, `existing`, `other` |
| `referred_by_client_id` | FK clients, nullable | Who brought them |
| `parent_id` | FK clients, nullable | Group of companies |
| `industry` | varchar, nullable | Free text with suggestions from existing values |
| `wilaya`, `city` | varchar, nullable | Wilaya from a seeded list |
| `website` | varchar, nullable | |
| `preferred_language` | varchar(5) | `fr`, `ar`, `en` or `mzb` (Mozabite, Tumzabt). Default `fr`. Drives the language of messages and PDFs |
| `phone` | **now nullable** | Company main line. Personal numbers move to `contacts` |
| `nif`, `nis`, `rc`, `ai`, `rib` | varchar(32), nullable | Algerian identifiers. Stored normalized (no spaces). Visible to `clients.legal` only |
| `notes` | existing | Shown as "About this client" |
| `contact` | existing | Copied to `contacts` in 05, dropped in 06 |

**`contracts`** (06): add `title` (varchar, nullable), for example "Hosting + email package". `amount_cents` stays, and from 06 on equals the sum of the contract's current items. Only `SyncContractAmount` writes it.

**`dues`** (07): add `renewal_state` (varchar(12), nullable: `notified`, `confirmed`, `declined`) and `renewal_state_at` (timestamp, nullable).

**`accounts`** (05): new type `historical`. **`payments`** (05): new method `historical`.

**`users`**: new role `technical` (05), `vault_access` boolean default false (08), `notification_preferences` JSON (07).

### 3.2 Relationship (05)

**`contacts`** (soft)

| Column | Type | Notes |
|---|---|---|
| `client_id` | FK | |
| `name`, `job_title` | varchar | |
| `is_primary`, `is_billing`, `is_technical`, `is_decision_maker` | boolean | One primary per client, kept by the action |
| `phone` | varchar(20), nullable | Normalized with `Phone` |
| `phone_is_whatsapp` | boolean | |
| `email` | varchar, nullable | |
| `preferred_language` | varchar(5), nullable | Falls back to the client's |
| `notes` | text, nullable | |
| `left_on` | date, nullable | The person left the company. Kept, never deleted |

**`tags`** (`name` unique, `color`) and **`taggables`** (`tag_id`, `taggable_type`, `taggable_id`, unique on all three). Used on clients and services.

**`attachments`** (soft): `client_id` (nullable for non-client files), `attachable_type`, `attachable_id`, `kind` (`contract_scan`, `spec`, `design`, `screenshot`, `document`, `other`), `original_name`, `path`, `mime`, `size_bytes`, `uploaded_by`. Always on `Storage::disk('private')`, served through an authorized route. Replaces the one-off attachment columns on contracts over time.

**`notes`** (soft): `client_id`, `service_id` (nullable), `kind` (`note`, `decision`, `warning`, `runbook`), `body` (markdown), `pinned` (boolean), `author_id`, `edited_at`. A `warning` shows as a banner on the client page. A `runbook` belongs on a service page ("how this server is set up").

**`interactions`** (soft)

| Column | Type | Notes |
|---|---|---|
| `client_id`, `contact_id` (nullable), `service_id` (nullable), `user_id` | FK | |
| `channel` | varchar(12) | `call`, `whatsapp`, `email`, `meeting`, `visit`, `sms`, `other` |
| `direction` | varchar(8) | `inbound` or `outbound` |
| `occurred_at` | datetime | |
| `summary` | varchar(255) | Required. What was said, in one line |
| `details` | text, nullable | |
| `outcome` | varchar(12), nullable | `positive`, `neutral`, `negative`, `no_answer` |
| `follow_up_on` | date, nullable | |
| `follow_up_user_id` | FK users, nullable | Defaults to the author |
| `follow_up_done_at` | timestamp, nullable | |

Index `(follow_up_user_id, follow_up_done_at, follow_up_on)` for the follow-up list.

### 3.3 The timeline: `client_events` (05)

| Column | Type | Notes |
|---|---|---|
| `id` | bigint | |
| `client_id` | FK | Required |
| `service_id` | FK, nullable | Set when the event concerns one service |
| `type` | varchar(64) | `ClientEventType` value, e.g. `service.activated` |
| `category` | varchar(16) | `relationship`, `communication`, `billing`, `service`, `technical`, `support`, `commercial`, `internal`. Copied from the type, for filtering |
| `audience` | varchar(12) | `general`, `billing`, `vault`, `owner`. Copied from the type, for filtering in SQL |
| `importance` | tinyint | 1 detail, 2 normal, 3 key moment |
| `subject_type`, `subject_id` | morph, nullable | The payment, ticket, note… the event is about |
| `occurred_at` | datetime (UTC) | Business time |
| `occurred_precision` | varchar(8) | `exact`, `day`, `month`, `year` |
| `actor_type` | varchar(8) | `user`, `system`, `import` |
| `actor_id` | FK users, nullable | |
| `summary` | varchar(255) | English sentence rendered at write time. Kept so the event reads correctly even if rendering code changes |
| `payload` | JSON | Structured snapshot. Amounts as `*_cents`. A `v` key versions the shape |
| `pinned` | boolean | Shown at the top of the client timeline |
| `dedupe_key` | varchar(191), nullable, unique | For backfills and jobs that must not write twice, e.g. `overdue:due:42` |
| `batch_uuid` | char(36), nullable | Groups events written by one user action |
| `redacted_at`, `redacted_by` | nullable | The owner can blank a payload (personal data entered by mistake). The row and its type stay |
| `created_at` | timestamp | Record time. No `updated_at`: rows are not edited |

Indexes: `(client_id, occurred_at, id)`, `(service_id, occurred_at, id)`, `(type, occurred_at)`, `(subject_type, subject_id)`.

### 3.4 Services (06, 07, 09)

**`service_types`** (the catalog)

| Column | Type | Notes |
|---|---|---|
| `kind` | varchar(20) | `ServiceKind` value (section 5) |
| `name` | varchar | "Google Workspace", "cPanel email", "Shared hosting", "Android app" |
| `description` | text, nullable | |
| `default_cycle` | varchar(12), nullable | Prefills the contract item |
| `default_unit_amount_cents` | bigint, nullable | Price list |
| `unit_label` | varchar(20), nullable | "mailbox", "site", "app" |
| `default_supplier_id` | FK suppliers, nullable | |
| `warranty_months` | tinyint, nullable | For delivered work |
| `active`, `position` | | |

Unique `(kind, name)`.

**`services`** (soft)

| Column | Type | Notes |
|---|---|---|
| `client_id`, `service_type_id` | FK | |
| `kind` | varchar(20) | Copied from the type at creation. Never changes |
| `reference` | varchar(12), unique | `S-0001` |
| `name` | varchar | "Email – example.dz", "Shop app (Android)" |
| `hostname` | varchar, nullable | Lowercase, no scheme, no `www.`. Groups services on one domain |
| `identifier` | varchar, nullable | Package name, bundle id, server IP, repository. Searchable |
| `status` | varchar(12) | `pending`, `in_progress`, `active`, `suspended`, `ended` |
| `end_reason` | varchar(24), nullable | Section 4.1 |
| `scheduled_end_on`, `scheduled_end_reason` | nullable | Ends at period end after a declined renewal |
| `replaced_by_service_id` | FK services, nullable | Migration to a new service |
| `managed_by` | varchar(12) | `us`, `client`, `third_party`. Who controls the account at the provider |
| `supplier_id` | FK suppliers, nullable | Registrar, host, Google, Apple |
| `assigned_to` | FK users, nullable | Technical owner on our side |
| `ordered_on`, `started_on`, `activated_on`, `suspended_on`, `ended_on` | date, nullable | Set by the status actions |
| `warranty_until` | date, nullable | Free fixes until this date |
| `is_legacy` | boolean | Created from an old contract, awaiting classification (06.5) |
| `details` | JSON | Validated by the kind's Data class (section 5) |
| `description` | text, nullable | |

Indexes: `(client_id, status)`, `(kind, status)`, `hostname`, `identifier`, `(assigned_to, status)`.

**`service_status_changes`**: `service_id`, `from_status`, `to_status`, `end_reason`, `reason` (text), `effective_on` (date), `changed_by`, `created_at`. Queryable history for churn and duration reports. Each row also has its timeline event.

**`contract_items`** (06)

| Column | Type | Notes |
|---|---|---|
| `contract_id` | FK | |
| `service_id` | FK, nullable | Null for a line that is not a service (setup fee, discount) |
| `description` | varchar | |
| `quantity` | int unsigned | Default 1 (e.g. 25 mailboxes) |
| `unit_amount_cents` | bigint | |
| `amount_cents` | bigint | `quantity × unit`, stored |
| `included_minutes` | int, nullable | Maintenance hours included per period (09) |
| `starts_on`, `ends_on` | date, nullable | An item removed mid-life keeps its row with `ends_on` |
| `position` | smallint | |

**`service_deadlines`** (07): `service_id`, `kind` (`registry_expiry`, `hosting_expiry`, `ssl_expiry`, `store_membership`, `store_target_api`, `certificate`, `license`, `custom`), `label`, `due_on`, `recurs` (`none`, `yearly`), `source` (`manual`, `monitor`), `status` (`open`, `handled`, `missed`, `dismissed`), `handled_on`, `handled_by`, `handled_note`, `next_deadline_id`, `assigned_to`. Index `(status, due_on)`.

**`monitors`** (07): `service_id`, `kind` (`http`, `ssl`, `dns_mx`, `dns_a`, `rdap_expiry`, `app_store_version`), `target`, `expected` (JSON: expected MX hosts, expected IP), `interval_minutes`, `enabled`, `status` (`unknown`, `up`, `warning`, `down`), `consecutive_failures`, `last_checked_at`, `last_changed_at`, `last_value` (JSON). **`monitor_results`**: `monitor_id`, `checked_at`, `status`, `latency_ms`, `value`. Pruned after 90 days; status changes live on in the timeline.

**`releases`** (09): `service_id`, `version`, `build`, `channel` (`production`, `staging`, `play_store`, `app_store`, `testflight`, `internal`), `status` (`planned`, `submitted`, `in_review`, `rejected`, `live`, `rolled_back`), `released_on`, `notes`, `rejected_reason`, `released_by`. Pivot `release_ticket`.

### 3.5 Operations (09)

**`tickets`** (soft): `reference` (`T-2027-0001`, unique), `client_id`, `service_id`, `contact_id`, `type` (`support`, `bug`, `change_request`, `maintenance`, `renewal_task`, `incident`, `question`), `priority` (`low`, `normal`, `high`, `urgent`), `status`, `channel` (`phone`, `whatsapp`, `email`, `in_person`, `internal`, `monitor`), `subject`, `description`, `assigned_to`, `opened_by`, `opened_at`, `first_response_at`, `resolved_at`, `closed_at`, `sla_due_at`, `billable`, `under_warranty`, `estimate_minutes`, `external_url`, `source_type`/`source_id` (monitor or deadline that opened it). Indexes `(status, assigned_to)`, `(client_id, status)`, `sla_due_at`.

**`ticket_comments`**: `ticket_id`, `user_id`, `body`, `is_internal` (default true; false means it may be shown to the client in a future portal).

**`time_entries`**: `user_id`, `client_id`, `service_id`, `ticket_id`, `contract_item_id` (all but the first two nullable), `worked_on` (date), `minutes`, `description`, `billable`. Indexes `(client_id, worked_on)`, `(user_id, worked_on)`.

### 3.6 Vault (08)

**`credentials`** (soft): `client_id`, `service_id`, `label`, `kind` (`login`, `ssh_key`, `api_key`, `recovery_codes`, `auth_code`, `certificate`, `secure_note`), `url`, `username`, `secret_ciphertext` (text), `key_version` (smallint), `owner` (`us`, `client`), `sensitivity` (`normal`, `high`), `rotate_every_days`, `rotated_at`, `expires_on`, `created_by`, `updated_by`.

**`credential_access_logs`** (append only, no `updated_at`): `credential_id`, `user_id`, `action` (`created`, `revealed`, `updated`, `rotated`, `deleted`, `denied`), `reason`, `ip`, `user_agent`, `created_at`.

### 3.7 Growth (10)

**`opportunities`** (soft): `client_id`, `title`, `kind` (`new_service`, `upsell`, `cross_sell`, `renewal_upgrade`, `win_back`, `project`), `service_type_id`, `related_service_id`, `source` (`manual`, `whitespace`, `deadline`, `monitor`, `ticket`, `warranty`, `renewal`), `source_key` (unique, nullable: stops a signal from creating the same opportunity twice), `stage`, `amount_cents`, `cycle`, `probability`, `expected_close_on`, `owner_id`, `lost_reason`, `lost_note`, `won_service_id`, `won_contract_id`, `closed_at`.

**`client_health_snapshots`**: `client_id`, `snapshot_on`, `score` (0–100), `band` (`green`, `amber`, `red`), `factors` (JSON list of reasons with points). Unique `(client_id, snapshot_on)`.

**`metric_snapshots`**: `month`, `metric`, `dimension` (nullable: a service kind or a client id), `value` (bigint). Unique `(month, metric, dimension)`.

### 3.8 Documents (11)

`billing_documents` (quote, proforma, invoice, credit note), `billing_document_lines`, `document_sequences` (one row per type and year, locked when a number is taken). Details in `11-invoicing.md`.

---

## 4. State machines

Every transition goes through one Action, which checks the transition is allowed, writes the status history where there is one, and writes one timeline event.

### 4.1 Service

| From | To | Action | Needs |
|---|---|---|---|
| `pending` | `in_progress` | Start | |
| `pending`, `in_progress` | `active` | Activate | Go-live date |
| `active` | `suspended` | Suspend | Reason |
| `suspended` | `active` | Resume | |
| any but `ended` | `ended` | End | End reason, date |
| `ended` | `active` | Reactivate | Reason |

End reasons: `canceled_by_client`, `not_renewed`, `non_payment`, `moved_to_competitor`, `replaced`, `project_completed`, `handed_over` (the client took it in-house), `other`. `replaced` requires `replaced_by_service_id`.

Reactivation keeps one record per real-world thing (the same domain coming back after a year). The status history shows the gap.

### 4.2 Client lifecycle (computed)

| Lifecycle | Rule |
|---|---|
| `prospect` | Has never had a service or a contract |
| `active` | At least one service in `pending`, `in_progress`, `active` or `suspended`, or one contract in `active` or `paused` |
| `former` | Had services or contracts, none live now |

`RefreshClientLifecycle` runs after every service or contract status change, and nightly as a safety net. A change writes `client.lifecycle_changed` (a key moment: "Became a former client").

"Dormant" and "at risk" are not lifecycles. They are signals from the health score (10).

### 4.3 Other machines

| Entity | Transitions |
|---|---|
| Ticket | `new → open → in_progress ⇄ waiting_client → resolved → closed`. `resolved → open` (reopen). Any open state → `canceled`. Resolved tickets close themselves after 7 days |
| Opportunity | `identified → contacted → proposal_sent → negotiation → won` or `lost`. `lost → identified` (reopen) |
| Deadline | `open → handled` (a recurring deadline then creates the next one), `open → missed` (nightly, once past `due_on`; it can still be handled late), `open → dismissed` (with a reason, e.g. "client manages it") |
| Renewal state on a due | `null → notified → confirmed` or `declined`. Payment status stays on the due itself |

---

## 5. Service kinds

`ServiceKind` is a PHP enum. Each kind has a details Data class, default deadlines and default monitors. The catalog (`service_types`) can hold many products per kind.

| Kind | Details (Data class fields) | Default deadlines | Default monitors |
|---|---|---|---|
| `domain` | registrar account owner, nameservers, DNS host, registered on, privacy | `registry_expiry` (yearly) | `rdap_expiry` where an RDAP server exists (not for `.dz` until a source is confirmed), `dns_a` |
| `hosting` | plan, server or IP, control panel URL, disk, location | `hosting_expiry` (yearly) | `http` on the main site |
| `email` | provider (`cpanel`, `google_workspace`, `microsoft_365`, `zoho`, `own_server`, `other`), mailbox count, storage, admin console URL | provider renewal if billed by the provider | `dns_mx` (expected MX hosts) |
| `website` | URL, staging URL, stack or CMS, repository URL, hosted on (service) | none | `http`, `ssl` |
| `web_app` | as website, plus environments | none | `http`, `ssl` |
| `android_app` | package name, Play Console owner (`us` or `client`), store URL, current version, target SDK, last release | `store_target_api` (yearly, Google Play's deadline, usually 31 August; the date is a setting) | none (Google Play has no public lookup) |
| `ios_app` | bundle id, Apple team owner, App Store URL, current version, last release | `store_membership` (yearly, Apple Developer Program) when the account is ours | `app_store_version` (public iTunes lookup) |
| `software` | repository URL, environments, stack | none | none |
| `maintenance` | scope, response commitment | none | none |
| `seo_marketing` | platforms, reporting day | none | none |
| `other` | key/value list (max 20) | none | none |

Adding a kind = enum case + Data class + defaults + a form section. Adding a product = a catalog row in settings.

---

## 6. Services and billing: coupling rules

The service and billing modules stay separate, but some actions on one must offer an action on the other. The rule: **Khazna proposes, a person confirms.** Nothing changes money silently.

| Action | What Khazna proposes |
|---|---|
| End a service that is the only item of an active recurring contract | Cancel the contract too (checked by default). The existing rule then cancels its open future dues |
| End a service that is one item among several | End the item. The contract amount is re-synced, so dues generated afterwards use the new amount. Open dues already generated are listed, with an option to adjust each |
| Suspend a service | Nothing. The client still owes what is due |
| Cancel a contract | List its services and offer to end them with reason `not_renewed` |
| Client declines a renewal (07) | Cancel that renewal's due, mark it `declined`, schedule the services' end on the last paid day |
| A due becomes paid | Write `renewal.paid` on each service of the contract |
| Change an item's quantity (e.g. 25 → 30 mailboxes) | Re-sync the contract amount and update the service's mailbox count in one action |

---

## 7. The timeline

### 7.1 Writing

`TimelineWriter` is the only code that inserts into `client_events`, the same way `LedgerWriter` is the only code that inserts ledger entries.

```php
$timeline->record(
    type: ClientEventType::ServiceActivated,
    client: $service->client,
    service: $service,
    subject: $service,
    payload: ['v' => 1, 'name' => $service->name, 'kind' => $service->kind->value],
    occurredAt: $activatedOn,          // optional, defaults to now
    precision: EventPrecision::Day,    // optional
);
```

The writer:
- must be called inside the caller's transaction (it asserts `DB::transactionLevel() > 0`);
- takes category, audience and importance from the type, never from the caller;
- refuses payload keys that look like secrets (`password`, `secret`, `token`, `auth_code`, `key`), recursively;
- renders and stores `summary`;
- sets `actor` from the authenticated user, or `system` in console and queue context, or `import` when called by a backfill.

Rows are never updated except through `PinEvent` and `RedactEvent` (owner only). The model refuses `update()` and `delete()` otherwise.

### 7.2 Reading

- One query on `(client_id, occurred_at desc, id desc)` with cursor pagination, 50 per page.
- **Audience is filtered in SQL** from the viewer's capabilities: `billing` needs `billing.view`, `vault` needs `vault.use`, `owner` needs owner.
- **Amounts are hidden by the renderer**: for a viewer without `billing.view`, every `*_cents` payload value is dropped before the event reaches page props. A `service.ended` event is visible to a technician, its amount is not.
- Filters: category, service, importance (key moments only), date range, author, text in summary.
- Backfilled events (`actor_type = import`) and approximate dates (`occurred_precision` other than `exact`) show a small marker.

### 7.3 Event catalog

The full list lives in `ClientEventType`. Importance: 1 detail, 2 normal, 3 key moment.

| Type | Category | Audience | Imp. | Written by | Phase |
|---|---|---|---|---|---|
| `client.added` | relationship | general | 2 | CreateClient, ImportClients | 05 |
| `client.updated` | relationship | general | 1 | UpdateClient (name, kind, legal identity only) | 05 |
| `client.lifecycle_changed` | relationship | general | 3 | RefreshClientLifecycle | 05 |
| `history.milestone` | relationship | general | 3 | RecordHistoryMilestone (e.g. "First website delivered", 2020) | 05 |
| `contact.added`, `contact.updated`, `contact.left` | relationship | general | 1, 1, 2 | Contact actions | 05 |
| `file.attached` | relationship | general | 1 | StoreAttachment | 05 |
| `note.added` | internal | general | 1 | AddNote | 05 |
| `decision.recorded`, `warning.added` | internal | general | 3, 2 | AddNote (by kind) | 05 |
| `interaction.logged` | communication | general | 2 | LogInteraction | 05 |
| `follow_up.completed` | communication | general | 1 | CompleteFollowUp | 05 |
| `reminder.sent` | communication | billing | 1 | Due reminder (existing) | 05 |
| `contract.created`, `contract.amended`, `contract.status_changed` | billing | billing | 2 | Contract actions (existing) | 05 |
| `due.created`, `due.postponed`, `due.canceled` | billing | billing | 1 | Due actions (existing). Canceling all future dues of a contract writes one event, not one per due | 05 |
| `due.adjusted` | billing | billing | 1 | AdjustDueAmount | 06 |
| `due.overdue` | billing | billing | 2 | Nightly job, once per due | 05 |
| `payment.recorded`, `payment.reversed` | billing | billing | 2 | RecordPayment, ReversePayment (existing) | 05 |
| `history.payments_imported` | billing | billing | 1 | ImportPastPayments | 05 |
| `milestone.delivered` | service | general | 2 | MarkMilestoneDelivered (existing) | 05 |
| `milestone.requested` | billing | billing | 1 | MarkMilestoneRequested (existing) | 05 |
| `service.ordered`, `service.started` | service | general | 2, 1 | Service actions | 06 |
| `service.activated`, `service.ended`, `service.reactivated`, `service.replaced` | service | general | 3 | Service actions | 06 |
| `service.suspended`, `service.resumed` | service | general | 2 | Service actions | 06 |
| `service.changed`, `service.assigned` | service | general | 1 | UpdateService (tracked fields only), AssignService | 06 |
| `renewal.notified`, `renewal.confirmed` | commercial | general | 1, 2 | Renewal actions | 07 |
| `renewal.declined` | commercial | general | 3 | DeclineRenewal | 07 |
| `renewal.paid` | billing | general | 2 | On payment of a renewal due | 07 |
| `deadline.handled`, `deadline.missed` | technical | general | 2, 3 | Deadline actions and job | 07 |
| `monitor.down`, `monitor.recovered` | technical | general | 2, 1 | Monitor runner | 07 |
| `monitor.moved_away` (MX or A record no longer ours) | technical | general | 3 | Monitor runner | 07 |
| `credential.added`, `credential.rotated`, `credential.removed` | technical | vault | 1 | Vault actions. **Reveals are not timeline events**; they go to the access log | 08 |
| `ticket.opened`, `ticket.resolved`, `ticket.reopened` | support | general | 1 (2 if urgent) | Ticket actions | 09 |
| `release.live`, `release.rejected` | technical | general | 2 | Release actions | 09 |
| `opportunity.created`, `opportunity.won`, `opportunity.lost` | commercial | general | 1, 3, 2 | Opportunity actions | 10 |
| `document.issued`, `document.sent` | billing | billing | 2, 1 | Document actions | 11 |

### 7.4 Backfill

`php artisan timeline:backfill` builds events from rows that existed before 05: clients, contracts (and their status changes from the audit log), dues, postponements, cancellations, payments, reversals, reminders, milestones. Each backfilled event has `actor_type = import`, `occurred_at` from the source row, and `dedupe_key = backfill:{type}:{subject}:{id}`, so a second run writes nothing.

`client.added` from backfill reads "Added to Khazna", not "Became a client": the date a row was typed in is not the date the relationship started. The real start is recorded with `client_since` and a `history.milestone`.

### 7.5 Why not the alternatives

| Option | Rejected because |
|---|---|
| Show the spatie audit log as the timeline | Field diffs ("starts_on: 2026-12-02 → 2026-01-02") are not a story. No business date, no audience, no importance. It stays as the forensic log for the owner |
| Build the timeline at read time with a UNION over payments, dues, tickets, notes… | Every new module changes one big query. Pagination and filtering get slow and fragile. Deleted subjects vanish from history. Backdated events cannot be expressed |
| Full event sourcing (state rebuilt from events) | Far too heavy for the team and the problem. Tables stay the source of truth; events are the story |

---

## 8. Authorization

Roles map to capabilities in one place (`Role::capabilities()`). Policies and the frontend `abilities` map use capabilities only. The owner keeps every capability through `BasePolicy::before`.

| Capability | owner | finance | account_manager | technical |
|---|:-:|:-:|:-:|:-:|
| `clients.view` | ✓ | ✓ | ✓ | ✓ |
| `clients.manage` (create, edit, contacts) | ✓ | ✓ | ✓ | |
| `clients.legal` (NIF, NIS, RC, AI, RIB) | ✓ | ✓ | | |
| `notes.manage`, `interactions.manage` | ✓ | ✓ | ✓ | ✓ |
| `services.view` | ✓ | ✓ | ✓ | ✓ |
| `services.manage` (create, edit, status) | ✓ | | ✓ (create only) | ✓ |
| `billing.view` (amounts, dues, payments, balances, billing events) | ✓ | ✓ | ✓ | |
| `billing.manage` (existing finance actions) | ✓ | ✓ | | |
| `money.view` (accounts, ledger, forecast) | ✓ | ✓ | | |
| `tickets.view` | ✓ | ✓ | ✓ | ✓ |
| `tickets.manage`, `time.log` | ✓ | | | ✓ |
| `vault.use` | ✓ | per user | per user | per user |
| `vault.audit` (access log, offboarding report) | ✓ | | | |
| `opportunities.manage` | ✓ | | ✓ | |
| `insights.view` (health, revenue) | ✓ | ✓ | ✓ (no margins) | |
| `insights.margin` (costs, time cost, margins) | ✓ | | | |
| `catalog.manage`, `settings.manage` | ✓ | | | |
| `team.*` (employees, payroll, attendance) | as today | as today | | |

`vault.use` also requires: the user's `vault_access` flag, two-factor authentication enabled, and a password confirmation in the last 15 minutes.

Built in phase 05: `App\Enums\Capability` and `Role::capabilities()` are the reference. Beyond the table above they include `clients.import`, `costs.manage` (recurring costs, suppliers, categories), `money.admin` (creating accounts), `attendance.view`, `team.manage`, `users.manage`, `offices.manage` and `audit.view`. The `services.*`, `tickets.*`, `vault.*`, `opportunities.*` and `insights.*` capabilities are added by their phases.

---

## 9. Scheduled jobs

One cron line runs `schedule:run` every minute, as today. Each job is idempotent and uses `withoutOverlapping()`.

| Job | When (Algiers) | Phase |
|---|---|---|
| `dues:generate` | 01:00 (existing) | |
| `timeline:overdue` | 01:15 | 05 |
| `backup:run`, `backup:clean` | 02:30 | 05 |
| `clients:refresh-lifecycle` | 01:30 | 05 |
| `services:apply-scheduled-ends` | 01:45 | 07 |
| `deadlines:refresh` (missed, next yearly instance) | 02:00 | 07 |
| `monitors:run` (dispatches monitors whose interval has passed; at most 20 per minute, 10 s timeout each) | every minute | 07 |
| `monitors:prune` | Sunday 03:00 | 07 |
| `notifications:digest` | 07:30 | 07 |
| `vault:rotation-due` | 02:15 | 08 |
| `tickets:auto-close` | 02:20 | 09 |
| `insights:health` | 03:00 | 10 |
| `opportunities:signals` | 04:00 | 10 |
| `insights:monthly-snapshot` | 1st of the month, 03:30 | 10 |

---

## 10. Secrets

Summary; the full design is in `08-credentials-vault.md`.

- Encrypted with `VAULT_KEY`, a key separate from `APP_KEY`, kept only in the server's `.env` and in the owner's offline copy. A database dump alone reveals nothing.
- The plaintext binds the credential id, so a ciphertext copied onto another row fails to decrypt.
- `key_version` allows key rotation with a re-encrypt command.
- Values reach the browser only through `POST /credentials/{id}/reveal`, never through Inertia props, and every reveal is logged.
- Honest limit: on shared hosting, whoever takes over the server gets both the database and the key. That is why the most powerful accounts stay in a dedicated password manager (README, decision 3).

---

## 11. Scale

Today: 32 clients. The design targets 5,000 clients, 50,000 services and 5 million timeline events without changes:

- Every list uses an index that starts with its main filter (see the index lists above) and cursor or keyset pagination.
- Client page counters (active services, ARR, balance) are computed by grouped queries, never per row.
- Metrics read snapshots, not live scans of history.
- Monitor results are pruned; only status changes are kept forever (in the timeline).

---

## 12. Migrating the existing data

Order matters. Each step is a migration or a command, idempotent, tried first on staging with a copy of production.

1. **05**: add the client columns. Backfill `code` in id order. `lifecycle` from contracts.
2. **05**: copy each client's `contact`, `phone`, `email` into a primary contact, unless the phone is shared by three or more clients (a placeholder). The Data quality page lists those clients.
3. **05**: History accounts are created on first use, one per office. On the "Periods before Khazna" screen, the owner records each contract's running period as paid before Khazna or still owed. The due canceled with "is already" stays canceled: it came from a wrong start date, not a real period.
4. **05**: `timeline:backfill`.
5. **06**: create the catalog with one entry per kind, plus "Legacy subscription" (kind `other`).
6. **06**: for each contract with a client, create one legacy service (`is_legacy = true`, status from the contract, `activated_on = starts_on`) and one contract item carrying the full amount. Contract amounts must be identical before and after (a check in the migration).
7. **06**: the owner classifies the legacy services on the classification screen. Each classification sets the type, kind, name and hostname, and clears `is_legacy`.
8. **06**: drop `clients.contact`.

Nothing in the dues, payments or ledger tables is rewritten.
