# Phase 06: Services

| | |
|---|---|
| Effort | 3 weeks |
| Depends on | 05 |
| Outcome | Every client's services (email, hosting, domains, websites, apps, software, maintenance) are listed with their status, technical details, who looks after them, and what pays for them. The 31 existing contracts are attached to real services |
| Requirement IDs | CAT-01..04, SVC-01..12, BIL-01..08, LEG-01..05 |

Model reminder (`architecture.md` sections 2, 3.4, 5, 6): a **service** is what we run; a **contract** is how it is paid; **contract items** connect them. The dues engine keeps reading `contracts.amount_cents`, which becomes the sum of the items.

---

## 06.1 Catalog

- [x] **CAT-01** `ServiceKind` enum (domain, hosting, email, website, web_app, android_app, ios_app, software, maintenance, seo_marketing, other) and the `service_types` table.
- [x] **CAT-02** Seed one catalog entry per kind with sensible defaults (domain: yearly; email: yearly, unit "mailbox"; android_app: no cycle, warranty 3 months), plus "Legacy subscription" (kind `other`, inactive for new services).
- [x] **CAT-03** Catalog screen under Settings (`catalog.manage`): add, edit, reorder, deactivate. Defaults: cycle, unit price, unit label, supplier, warranty months.
- [x] **CAT-04** A deactivated type stays on its existing services and disappears from the create form.

Notes (06.1):
- The catalog lives at `/catalog`, its own entry in the sidebar for `catalog.manage` (owner), not inside Settings, which stays `settings.manage`. Moving it later is a one-line change.
- Catalog prices are billing information: people without `billing.view` (the `technical` role) see the catalog types in the service form without their default price.

## 06.2 Services

- [x] **SVC-01** `services` and `service_status_changes` tables. `reference` `S-0001`, assigned in creation order.
- [x] **SVC-02** One `spatie/laravel-data` class per kind for `details` (fields in `architecture.md` section 5). Unknown keys are refused. One Vue form section per kind.
- [x] **SVC-03** Normalization on save: `hostname` lowercased, without scheme, path, `www.` or trailing dot. `identifier` validated per kind (Android package name, iOS bundle id). Both indexed and searchable.
- [x] **SVC-04** "Add service" from the client page: pick a catalog type, fill the kind's form, then choose billing: **add to an existing contract** of this client, **new contract** (cycle and price prefilled from the catalog), or **not billed** (included, warranty, internal). `CreateService` and the billing action run in one transaction. Writes `service.ordered` (and `contract.created` or `contract.amended`) with the same `batch_uuid`.
- [x] **SVC-05** Status actions (`architecture.md` 4.1): Start, Activate, Suspend, Resume, End, Reactivate, Replace. Each writes a `service_status_changes` row and one timeline event. Replace opens a prefilled form for the successor and ends the old service with reason `replaced`. Billing proposals follow `architecture.md` section 6.
- [x] **SVC-06** Service page. Header: name, reference, kind, status, client, hostname or identifier, assigned person, managed by, supplier. Tabs: **Overview** (details, key dates, warranty, billing panel from BIL-05), **Timeline** (the client timeline filtered on this service), **Notes** (including runbooks), **Files**. Deadlines and monitors (07), credentials (08), tickets and releases (09) are added by their phases.
- [x] **SVC-07** Services list across all clients: filters kind, status, assigned person, supplier, managed by, legacy; search on name, reference, hostname, identifier; Excel export.
- [x] **SVC-08** Services tab on the client page: services on the same hostname are grouped (domain, hosting, email and website of `example.dz` together), then apps, then the rest. Ended services are folded away with their end reason and date.
- [x] **SVC-09** Assign a technical owner. "My services" filter.
- [x] **SVC-10** Editing writes `service.changed` with before and after for tracked fields only (name, hostname, identifier, plan, mailbox count, managed by, supplier). Other edits go to the audit log only.
- [x] **SVC-11** `RefreshClientLifecycle` now counts services (`architecture.md` 4.2).
- [x] **SVC-12** Global search includes services. Runbook notes (`kind = runbook`) appear on the service page under "How it is set up".

Notes (06.2):
- `App\Data\ServiceDetails\*`, one class per kind. Their static helpers are named `inputRules()`, `parseInput()` and `loadStored()`: spatie/laravel-data treats any static method starting with `from` as a creation method and `rules()` as its own validation hook, and both caused infinite recursion. The base class says so.
- The status machine is `ServiceTransition` (`ChangeServiceStatus`); `RecordStatusChange` keeps the history. Replace is `ReplaceService`: the successor is created, takes over the old service's lines (optional), and the old one ends with reason `replaced` and `service.replaced`.
- Ending a service settles its billing (`EndServiceBilling`): when it is the only current line of a contract (other lines, if any, being discounts or free), the dialog proposes canceling the contract (checked by default); when the contract bills other things too, only its line stops. Dues already generated keep their amount and can be adjusted (BIL-04).
- The other way round (architecture 6), canceling a contract lists the live services only it pays for and proposes ending them as "not renewed" (checked by default, `EndContractServices`), in the same request, so the client becomes `former` when nothing is left. Someone without `services.manage` (finance) cancels the contract only; the services stay live and the message names them. A client with live services cannot be deleted.
- Status dates read forward: a change cannot be dated before the previous one, except the first step of a bare order recorded after work began, which moves the order date back (history rows are never edited).
- The client timeline takes a `service` filter; events of a service link to its page for people who can see services.
- Global search lists services (name, reference, hostname, identifier), live ones first, for `services.view`.

## 06.3 Linking services to billing

- [x] **BIL-01** `contract_items` table. `SyncContractAmount` becomes the only writer of `contracts.amount_cents` (sum of items without an `ends_on` in the past). Invariant test over every contract.
- [x] **BIL-02** Contract form with lines: each line is a service of this client (or a free-text line such as a setup fee), quantity, unit price. Negative lines are allowed for discounts; the contract total must stay above zero.
- [x] **BIL-03** Changing lines writes one `contract.amended` event with the lines before and after. The existing rule stays: only dues generated afterwards use the new amount. The form lists open dues already generated for this contract and offers to adjust each.
- [x] **BIL-04** `AdjustDueAmount` action (`billing.manage`): changes an open due's amount with a reason; refused below what is already paid. Writes `due.adjusted`.
- [x] **BIL-05** `PaidThrough` support class: for a recurring contract, the last day covered by its latest fully paid period (period start + cycle − 1 day, using `CycleArithmetic`); for a service, the latest among its current recurring items. Unit tests with hand-computed dates, including anchors on the 29th, 30th and 31st.
- [x] **BIL-06** Billing panel on the service page: current and past contracts with the item amount, cycle, status, paid through, next due. Without `billing.view`: the panel shows contract status and paid-through only, no amounts.
- [x] **BIL-07** Cost links: lines of supplier contracts (direction `out`) can point to a service too. The service page shows its yearly cost to `insights.margin`. Margins are computed in 10.
- [x] **BIL-08** "Quantity follows the service": changing an email item's quantity updates the service's mailbox count, and the reverse, in one action.

Notes (06.3):
- A line is current while `ends_on` is empty or after today; removing a line sets `ends_on` to today and keeps the row. `SyncContractAmount` is the only writer of `contracts.amount_cents`; a total at or below zero is refused on `lines`.
- The contract form edits lines on the contract page and when creating a recurring contract. The edit from the contracts list sends an amount only: it changes the single line of a one-line contract and is refused for a contract of several lines or units. A project's lines can be reworded or relinked, not repriced (its total is its milestones').
- BIL-03 "adjust": the open dues at another amount than the contract are listed on the contract page ("Open dues at another amount"), not inside the form, each with Adjust. `AdjustDueAmount` applies to open dues of recurring contracts only; milestones keep their own rebalancing.
- BIL-08 runs both ways, for a client's subscriptions only (not projects, not supplier seats); when a contract has several lines for the email service, only the line that billed the old count follows: editing the mailbox count updates the email line (a checkbox in the form, checked by default; unchecked, billing is left alone), and changing the line's quantity updates the service through `SetMailboxCount`, in the same transaction.
- Tests: `tests/Feature/Phase6/BillingLinesTest.php` checks after each scenario that every contract with lines bills exactly their sum.

## 06.4 Existing contracts: migration and classification

- [x] **LEG-01** Migration (`architecture.md` section 12, steps 5 and 6): one legacy service and one item per client contract. Status from the contract, `activated_on` from `starts_on`. The migration aborts if any contract amount differs before and after. No row of `dues`, `payments` or `account_entries` changes (checked by a checksum in the test on a production copy).
- [x] **LEG-02** Classification screen (`catalog.manage`): one row per legacy service with client, amount, cycle and anchor date. Per row: catalog type, name (prefilled "type – client"), hostname or identifier. Bulk save. Each saved row clears `is_legacy` and writes `service.changed`.
- [x] **LEG-03** "This contract covers several services" on a row: split into several services, each with its own item. The item amounts must add up to the contract amount, or saving is refused.
- [x] **LEG-04** The Data quality page lists remaining legacy services and contract lines without a service.
- [ ] **LEG-05** Drop `clients.contact` once CTC-04 is verified in production.

Notes (06.4):
- The migration is `2026_12_03_100002_bring_contracts_into_services`, which calls `App\Support\Legacy\LegacyServices::run()` (query builder only, safe to run twice, aborts if any amount moves). Supplier contracts get their one line too, without a service. Paused contracts give a suspended service and canceled ones an ended service.
- Scenario 4 is tested on 31 synthetic contracts with dues, payments and ledger entries (`tests/Feature/Phase6/LegacyTest.php`). Before deploying, run the migration once on a copy of production and compare the three checksums by hand.
- Classification is at `/services/classify`, linked from the Services list and the Data quality page. A split creates the extra services as active from the legacy service's start, and is offered only for a running service billed by exactly one line.
- LEG-05 is not done: `clients.contact` is still read by the client form, import, export, client page and statement. Drop it in a later release, once CTC-04 has been checked in production.

---

## Acceptance scenarios

1. "Email – example.dz" is added from the Google Workspace type with 25 mailboxes at 1,200 DA per mailbox per year, as a new contract. The contract is yearly at 30,000 DA, dues are generated as before, and the timeline shows `service.ordered` and `contract.created` in one batch.
2. The mailbox count goes to 30: the item and the contract become 36,000 DA, the next generated due uses 36,000 DA, and the already generated open due is listed with an "adjust" option.
3. Ending a service that is the only line of its contract proposes canceling the contract (checked). After confirming: the contract is canceled, its open future dues are canceled, and if the client has nothing else live it becomes `former`. All three events share one `batch_uuid`.
4. On a copy of production, the migration creates 31 legacy services and 31 items; every contract amount is unchanged; the dues, payments and ledger checksums are unchanged.
5. A legacy contract split into website + hosting is refused when the two amounts do not add up to the contract amount, and accepted when they do.
6. A technician opens a service: sees status, details, paid-through and the timeline; sees no amount; can activate the service; cannot edit contract lines.
7. An ended domain is reactivated: the status history shows the gap, and the client's lifecycle goes back to `active`.
8. A yearly contract anchored on 15 Jun 2026 whose 15 Jun 2026 due is paid shows "paid through 14 Jun 2027".
9. Searching `com.example.app` finds the Android service.

## Exit checklist

- [ ] Every legacy service classified with the owner (the Data quality page shows none left).
- [ ] Every new contract since the deploy has its lines linked to services.
- [ ] Client pages show the Services tab for all 32 clients, and the technician role has been tried by a real team member.

## Open questions

| # | Question | Default |
|---|---|---|
| 1 | Are any of the 31 contracts packages of several services? | Answered during classification (LEG-03) |
| 2 | Is email hosting priced per mailbox or as a flat plan? | Per mailbox (quantity), set per catalog entry |
| 3 | Are domains registered in our registrar account or the client's? | Ours (`managed_by = us`) unless set otherwise per domain |
| 4 | Naming convention for services | "Kind – hostname" for domain-based services, "App name (Android)" for apps |
