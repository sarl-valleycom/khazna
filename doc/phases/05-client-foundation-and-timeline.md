# Phase 05: Client foundation and timeline

| | |
|---|---|
| Effort | 3 weeks (05.0 is the first 2 to 3 days) |
| Depends on | Phases 00–04 (deployed) |
| Outcome | Every client has a real profile, its people, and one timeline that tells the whole story, including the money history from before Khazna. The data entered on 2 Dec 2026 is cleaned up |
| Requirement IDs | FIX-01..07, CAP-01..04, CLI-01..09, CTC-01..05, TML-01..10, INT-01..06, HIS-01..05 |

Why this comes first: every later phase (services, renewals, tickets) writes to the timeline. If the timeline comes later, those phases have to be revisited to add their events, and the history between them is lost.

---

## 05.0 Quick fixes on today's data

Do these first and deploy them on their own. The first renewal dues are generated in December.

- [x] **FIX-01** Add `*.sql`, `*.sql.gz` and `*.dump` to `.gitignore`. Delete `u643801577_khazna_db.sql` from the repository folder once the phase no longer needs it, and keep production dumps outside any project folder. It contains password hashes, login-code hashes, encrypted attendance codes and real client data.
- [ ] **FIX-02** Daily database backup with `spatie/laravel-backup`: encrypted archive, copied off the server (an S3-compatible bucket or another host), 30 daily + 12 monthly kept. A failed backup emails the owner. Restore it into a scratch database once a month and note the date in `deploy/`.
- [x] **FIX-03** Contract form: remove the default cycle. The user must pick one. (On 2 Dec, two yearly contracts were saved as monthly and had to be fixed.) From phase 06 on, the cycle is prefilled from the service type instead.
- [x] **FIX-04** New account type `historical`, and one "History (before Khazna)" account per office, opening date 2000-01-01. One per office because an office-restricted user can only use their own office's accounts.
  - Left out of: cash position, account list totals, dashboard, forecast, reconciliation, cash report, the payment account picker for ordinary payments.
  - Included in: client statements, client lifetime value, the client timeline.
  - `LedgerWriter` is unchanged: a payment into it still writes exactly one entry.
  - Notes: created on first use by `ResolveHistoryAccount` (the user's own office, or the first active office), not seeded by a migration. Excluded through `Account::withoutHistory()` at every cash surface; the accounts page lists History accounts apart, and nobody can edit them (`AccountPolicy::update`).
- [x] **FIX-05** "Mark as paid before Khazna" on an open due (`billing.manage`): asks for the date paid (may be before the account opening date of real accounts) and an optional note, then records a payment with method `historical` into the History account. The due's status follows the existing rules.
  - Notes: `SettleDueBeforeKhazna`, through `RecordPayment`, which now refuses the History account for any other method and the History method for any other account. Owner and finance only (`DuePolicy::recordHistory`); the amount cannot exceed what remains. Shown on the client and contract pages, not on triage.
- [x] **FIX-06** Contract form, **"This subscription already exists"** checkbox. When checked:
  - The date field reads "Current period started on" (instead of "Starts on").
  - A second question: "Is the current period paid?" — *Paid before Khazna* / *Not paid yet* / *Partly paid* (amount).
  - *Paid before Khazna* creates the current period's due and settles it as in FIX-05, in the same transaction as the contract. *Partly paid* records the amount the same way and leaves the rest open. *Not paid yet* creates the due as an ordinary open due.
  - This replaces the workaround seen on 2 Dec (moving the start date, then canceling the generated due with "is already").
  - Notes: `RecordCurrentPeriod`, inside `CreateContract`'s transaction. The current period is computed by `BillingPeriod` exactly as the dues engine computes periods. An account manager can bring in an unpaid existing subscription but not record a payment before Khazna.
- [x] **FIX-07** **Periods before Khazna** screen (`/contracts/current-periods`, owner and finance): lists active recurring contracts whose period running today has no due, and records for each one "Paid before Khazna" (with an optional date) or "Not paid yet", in one transaction.
  - Notes: changed from the planned one-off command. The production audit log shows the due canceled with "is already" was generated from a wrong start date (2 Dec, corrected to 2 Jan), so it is not a real period and stays canceled. The real gap was different: 30 of the 31 contracts had no due at all for the period running today. The screen fills that gap, and a canceled due on the running period counts as "already decided".

Notes:
- FIX-02 is still open. `deploy/backup.sh` already exists (daily mysqldump and private files, checked for completeness, 30 days kept, optional off-site copy with rclone through `BACKUP_REMOTE`). What remains: confirm it runs in the host's cron, choose the off-site destination (open question 1) and set `BACKUP_REMOTE`, then test a restore.
- Do not edit contract start dates in production to "fix" the anchor. They are now the renewal anchors the team chose, and the dues engine relies on them. The real start of each relationship is recorded separately (05.6).

---

## 05.1 Capabilities

- [x] **CAP-01** `Capability` enum and `Role::capabilities()` (matrix in `architecture.md` section 8). `User::hasCapability()`.
- [x] **CAP-02** Replace the `Role::` checks in policies, queries and Data classes (9 files today) with capability checks. **No behavior change**: a test computes the current role × action matrix before the refactor and must pass unchanged after it.
- [x] **CAP-03** The frontend `abilities` map is built from capabilities.
- [x] **CAP-04** New role `technical`: sees clients, contacts, notes, interactions and the timeline without billing events or amounts. Gains services in 06, tickets in 09, vault (if granted) in 08. The users screen offers it.

---

Notes (05.1):
- Capabilities live in `App\Enums\Capability` and `Role::capabilities()`. Every policy and gate asks for capabilities; the few remaining `isOwner()` checks protect the owner role itself (last owner, ledger check). Billing pages, the dashboard, dues export and the client statement now require `billing.view`, so the `technical` role sees none of them; its home page sends it to Clients.
- `tests/Feature/Phase5/CapabilitiesTest.php` holds the full role × capability matrix.

## 05.2 Client profile

- [x] **CLI-01** Migration: the new `clients` columns (`architecture.md` 3.1). `phone` becomes nullable. Backfill `code` (`C-0001`…) in id order.
- [x] **CLI-02** Extract `CreateClient`, `UpdateClient`, `DeleteClient` actions from `ClientController` (they write timeline events from 05.4 on).
- [x] **CLI-03** Client form in sections: Identity (name, kind, legal name, parent group), Contact (main phone, email, website, address, wilaya, city, language), Relationship (client since + precision, source, referred by), Legal (NIF, NIS, RC, AI, RIB; shown only with `clients.legal`). Only the name is required.
- [x] **CLI-04** Tags: create on the fly, color, filter by tag on the client list.
- [x] **CLI-05** Client list: columns code, name, lifecycle, tags, open balance (`billing.view`), next due date, last interaction. Filters: lifecycle, tag, wilaya, source, "missing data". Search by name, code, legal name, NIF, contact name or phone.
- [x] **CLI-06** `RefreshClientLifecycle` (rules in `architecture.md` 4.2, contracts only until 06 adds services). Runs after contract status changes and nightly. Writes `client.lifecycle_changed`.
- [x] **CLI-07** **Data quality** page (`clients.manage`): clients without a real phone (null, or shared by 3 or more clients), without any contact, companies without NIF, possible duplicates (same phone, same normalized name), contracts with no service (from 06). Each row links to the fix. A bulk action clears placeholder phones after a preview.
- [x] **CLI-08** Attachments: `attachments` table, upload on the client page (PDF, images, Office documents, 20 MB max), private disk, authorized download route with fixed content type and `nosniff`. Writes `file.attached`.
- [x] **CLI-09** Global search (Ctrl+K) across clients and contacts. Services join it in 06, tickets in 09.

Notes (05.2):
- Wilaya is free text with suggestions from values already used, not a seeded list: the official list changed recently and a wrong list is worse than none.
- Client codes follow the id (`C-0001`…), set right after the row is created.
- Placeholder phones: a number shared by three or more clients. The Data quality page lists them and removes one from every client in a single step (each change is on the clients' timelines).

## 05.3 Contacts

- [x] **CTC-01** `contacts` table and CRUD from the client page. Phone normalized with `Phone`.
- [x] **CTC-02** Role flags (primary, billing, technical, decision maker). Exactly one primary per client when there are contacts, kept by the action.
- [x] **CTC-03** "Left the company" sets `left_on` instead of deleting. Left contacts are greyed out and excluded from pickers.
- [x] **CTC-04** Migration: copy each client's `contact`/`phone`/`email` into a primary contact, skipping placeholder phones (shared by 3 or more clients).
- [x] **CTC-05** The WhatsApp reminder (existing) uses the billing contact's WhatsApp number when there is one, then the primary contact's, then the client's main phone.

Notes (05.3):
- The migration creates a contact only for clients that had a contact name; in production none had one, so no contacts were created and phones stayed on the clients.

## 05.4 Timeline engine

- [x] **TML-01** `client_events` table with its indexes (`architecture.md` 3.3).
- [x] **TML-02** `ClientEventType` enum: category, audience, importance, icon, and a summary renderer per type. `EventPrecision` enum.
- [x] **TML-03** `TimelineWriter` (`architecture.md` 7.1): only writer, asserts it runs inside a transaction, rejects secret-looking payload keys, sets the actor. The `ClientEvent` model refuses update and delete.
- [x] **TML-04** Wire the existing actions (one event each, same transaction): `CreateContract`, `UpdateContract` (only amount, cycle, dates), `ChangeContractStatus`, `CreateManualDue`, `GenerateDues` (`due.created`, importance 1), `PostponeDue`, `CancelDue`, `CancelOpenFutureDues` (one event per contract), `RecordPayment`, `ReversePayment`, the due reminder, `MarkMilestoneDelivered`, `MarkMilestoneRequested`, and the new client and contact actions.
- [x] **TML-05** Architecture test: every class in `app/Actions/{Clients,Contracts,Dues,Payments,Milestones}` (and later `Services`, `Tickets`, `Vault`) either calls `TimelineWriter` or is in an allowlist with a one-line reason (for example `ParseClientCsv`: reads only).
- [x] **TML-06** `timeline:overdue` nightly job: one `due.overdue` per due when it passes its date unpaid (`dedupe_key = overdue:due:{id}`).
- [x] **TML-07** `timeline:backfill` command (`architecture.md` 7.4). Idempotent. Run on staging, check a few clients by hand against the audit log, then run in production.
- [x] **TML-08** Timeline query: SQL audience filter from capabilities, cursor pagination, filters (category, service, key moments, date range, author, text). Amounts removed for viewers without `billing.view`.
- [x] **TML-09** Timeline component: grouped by year then month; icon, summary, author, date at the event's precision; link to the subject; markers for backfilled and approximate events; pinned events on top; "Key moments only" switch.
- [x] **TML-10** Owner actions on an event: pin or unpin, redact payload (asks for a reason; the type, date and actor stay).

Notes (05.4):
- `TimelineWriter` is a scoped service: every event written while handling one request shares a `batch_uuid`. `quietly()` suppresses events (used when importing past periods) and `asImport()` marks events as imported.
- The backfill reads contracts as they were created (from the audit log), so later changes show as their own `contract.amended` events. On production data it writes 78 events, and the overdue job one more.
- Timeline pages are served as JSON (`/clients/{id}/timeline`) with a cursor; the payload never leaves the server, only the summary written with the event.
- Redacting asks for a reason, which goes to the audit log (`event = redacted`).

## 05.5 Notes, interactions and follow-ups

- [x] **INT-01** `notes` table. Kinds `note`, `decision`, `warning` (`runbook` is used from 06). Markdown body, rendered safely (no raw HTML). Writes `note.added`, `decision.recorded` or `warning.added`.
- [x] **INT-02** Editing a note: the author within 24 hours, the owner any time. Every edit is in the audit log and the note shows "edited". Deleting: owner only, soft.
- [x] **INT-03** Warnings show as a banner at the top of the client page ("Pays only by CCP", "Talk to the manager, not the accountant").
- [x] **INT-04** `interactions` table and "Log interaction" form: channel, direction, contact, summary (required), details, outcome, follow-up date and person. Writes `interaction.logged`. Quick buttons on the client page: "Called", "WhatsApp", "Meeting".
- [x] **INT-05** Follow-ups: a "Follow-ups" tab on the home page with Overdue, Today and Next 7 days, for the current user (owner: everyone's, with a person filter). "Done" sets `follow_up_done_at` and offers to log what happened as a new interaction.
- [x] **INT-06** The composer on the client timeline: one box with three modes (note, decision, interaction).

Notes (05.5):
- Follow-ups have their own page (`/follow-ups`, in the sidebar) instead of a tab on the triage page: technical users, who have no triage page, need them too.
- Removing a note (owner) soft-deletes it and redacts its timeline entry.

## 05.6 Relationship history (before Khazna)

- [x] **HIS-01** "Client since" with precision on the client form. Setting it writes a `history.milestone` ("Became a client") at that date and precision.
- [x] **HIS-02** "Add a past event" (`clients.manage`): a title, an optional description, a date with precision. Writes `history.milestone`, marked as backfilled. For "First website delivered, 2020" and similar.
- [x] **HIS-03** "Import past payments" on a recurring contract (`billing.manage`): pick the first paid period; Khazna lists each period from there to the current one with the contract amount, editable per row (prices change over the years), plus the date paid (defaults to the period start). Confirm creates each past due and settles it into the History account, in one transaction. Writes one `history.payments_imported` event (count, total, period range) instead of one per payment.
- [x] **HIS-04** Past periods that are already in Khazna are skipped (the existing unique `(contract_id, period)` key protects this; the preview shows them as "already recorded").
- [x] **HIS-05** Client statement (existing PDF) shows History payments in their own section, "Before Khazna".

Notes (05.6):
- "Client since" is a field on the client, shown in the header; it does not write a `history.milestone` event, so changing it never leaves a wrong event behind.
- Imported past payments each appear on the timeline at the date they were paid, marked as imported, plus one event naming who imported them. The dues of past periods write no `due.created` events.
- The client statement shows them in their own table, "Earlier payments on record", worded for the client.

## 05.7 Client page

- [x] Header: name, code, lifecycle badge, tags, warnings banner, and a facts strip: client since, open balance and lifetime paid (`billing.view`), next due, last contact, contacts count.
- [x] Tabs: **Overview** (pinned notes, upcoming dues, open follow-ups, last 10 key moments), **Timeline**, **Billing** (contracts, dues, payments, statement; `billing.view`), **Contacts**, **Files**. Services (06), Tickets (09) and Credentials (08) tabs arrive with their phases.
- [x] ~~Every tab is its own Inertia partial reload~~ The tabs switch in the browser and keep their place in the address (`?tab=`); only the timeline loads separately, page by page, as JSON.


Notes (05.7):
- Checked in a browser against a copy of production data, at desktop width and at 390 px. The billing tab, the facts about money and the statement button exist only for users with `billing.view`.

---

## Acceptance scenarios

1. A yearly contract is created with "This subscription already exists", current period started 2 Jan 2026, "Paid before Khazna". The 2 Jan 2026 due exists and is paid before Khazna, cash balances are unchanged, the client's lifetime paid includes the amount, and `dues:generate` creates the 2 Jan 2027 due on schedule.
2. On the Periods before Khazna screen, one contract is marked paid before Khazna and one not paid: the first period is paid into the History account, the second is an overdue due, and the screen then lists neither. Saving the same period twice is refused.
3. A technician opens a client: sees contacts, notes and service-related events, but no payment, due, reminder or contract event, and no `*_cents` value anywhere in the page props.
4. `timeline:backfill` runs twice: the second run writes nothing.
5. A payment is recorded and then reversed: the timeline shows both events in order, with the amount, for finance.
6. A follow-up set for yesterday appears in the follow-up tab as overdue for its owner, and disappears when marked done.
7. "Import past payments" for 2021–2025 at changing prices creates five paid dues in the History account and one timeline event; the cash dashboard does not change.
8. A note containing `<script>` renders as text.
9. A client with a placeholder phone appears on the Data quality page; the bulk action clears the phone after preview and the client stays otherwise unchanged.

## Exit checklist

- [ ] Backups run daily off-site, and one restore has been tested.
- [ ] The dump file is out of the repository folder and `.gitignore` covers dumps.
- [ ] Capability refactor merged with the unchanged-matrix test green.
- [ ] Backfill run in production; three clients checked by hand.
- [ ] The owner has filled "client since" for at least the ten largest clients.
- [ ] Deployed to staging with a copy of production data (phones and emails anonymized), then production.

## Open questions

| # | Question | Default |
|---|---|---|
| 1 | Where do off-site backups go? | An S3-compatible bucket (Backblaze B2 or Cloudflare R2), encrypted before upload |
| 2 | Are the four repeated phone numbers definitely placeholders? | Yes, but the bulk clear runs only after the owner reviews the preview |
| 3 | Is the due canceled with "is already" really paid, and when? | Ask the owner before running FIX-07 |
| 4 | Which language for summaries in the timeline? | English, like the interface |
