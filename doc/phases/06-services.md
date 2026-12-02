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

- [ ] **CAT-01** `ServiceKind` enum (domain, hosting, email, website, web_app, android_app, ios_app, software, maintenance, seo_marketing, other) and the `service_types` table.
- [ ] **CAT-02** Seed one catalog entry per kind with sensible defaults (domain: yearly; email: yearly, unit "mailbox"; android_app: no cycle, warranty 3 months), plus "Legacy subscription" (kind `other`, inactive for new services).
- [ ] **CAT-03** Catalog screen under Settings (`catalog.manage`): add, edit, reorder, deactivate. Defaults: cycle, unit price, unit label, supplier, warranty months.
- [ ] **CAT-04** A deactivated type stays on its existing services and disappears from the create form.

## 06.2 Services

- [ ] **SVC-01** `services` and `service_status_changes` tables. `reference` `S-0001`, assigned in creation order.
- [ ] **SVC-02** One `spatie/laravel-data` class per kind for `details` (fields in `architecture.md` section 5). Unknown keys are refused. One Vue form section per kind.
- [ ] **SVC-03** Normalization on save: `hostname` lowercased, without scheme, path, `www.` or trailing dot. `identifier` validated per kind (Android package name, iOS bundle id). Both indexed and searchable.
- [ ] **SVC-04** "Add service" from the client page: pick a catalog type, fill the kind's form, then choose billing: **add to an existing contract** of this client, **new contract** (cycle and price prefilled from the catalog), or **not billed** (included, warranty, internal). `CreateService` and the billing action run in one transaction. Writes `service.ordered` (and `contract.created` or `contract.amended`) with the same `batch_uuid`.
- [ ] **SVC-05** Status actions (`architecture.md` 4.1): Start, Activate, Suspend, Resume, End, Reactivate, Replace. Each writes a `service_status_changes` row and one timeline event. Replace opens a prefilled form for the successor and ends the old service with reason `replaced`. Billing proposals follow `architecture.md` section 6.
- [ ] **SVC-06** Service page. Header: name, reference, kind, status, client, hostname or identifier, assigned person, managed by, supplier. Tabs: **Overview** (details, key dates, warranty, billing panel from BIL-05), **Timeline** (the client timeline filtered on this service), **Notes** (including runbooks), **Files**. Deadlines and monitors (07), credentials (08), tickets and releases (09) are added by their phases.
- [ ] **SVC-07** Services list across all clients: filters kind, status, assigned person, supplier, managed by, legacy; search on name, reference, hostname, identifier; Excel export.
- [ ] **SVC-08** Services tab on the client page: services on the same hostname are grouped (domain, hosting, email and website of `example.dz` together), then apps, then the rest. Ended services are folded away with their end reason and date.
- [ ] **SVC-09** Assign a technical owner. "My services" filter.
- [ ] **SVC-10** Editing writes `service.changed` with before and after for tracked fields only (name, hostname, identifier, plan, mailbox count, managed by, supplier). Other edits go to the audit log only.
- [ ] **SVC-11** `RefreshClientLifecycle` now counts services (`architecture.md` 4.2).
- [ ] **SVC-12** Global search includes services. Runbook notes (`kind = runbook`) appear on the service page under "How it is set up".

## 06.3 Linking services to billing

- [ ] **BIL-01** `contract_items` table. `SyncContractAmount` becomes the only writer of `contracts.amount_cents` (sum of items without an `ends_on` in the past). Invariant test over every contract.
- [ ] **BIL-02** Contract form with lines: each line is a service of this client (or a free-text line such as a setup fee), quantity, unit price. Negative lines are allowed for discounts; the contract total must stay above zero.
- [ ] **BIL-03** Changing lines writes one `contract.amended` event with the lines before and after. The existing rule stays: only dues generated afterwards use the new amount. The form lists open dues already generated for this contract and offers to adjust each.
- [ ] **BIL-04** `AdjustDueAmount` action (`billing.manage`): changes an open due's amount with a reason; refused below what is already paid. Writes `due.adjusted`.
- [ ] **BIL-05** `PaidThrough` support class: for a recurring contract, the last day covered by its latest fully paid period (period start + cycle − 1 day, using `CycleArithmetic`); for a service, the latest among its current recurring items. Unit tests with hand-computed dates, including anchors on the 29th, 30th and 31st.
- [ ] **BIL-06** Billing panel on the service page: current and past contracts with the item amount, cycle, status, paid through, next due. Without `billing.view`: the panel shows contract status and paid-through only, no amounts.
- [ ] **BIL-07** Cost links: lines of supplier contracts (direction `out`) can point to a service too. The service page shows its yearly cost to `insights.margin`. Margins are computed in 10.
- [ ] **BIL-08** "Quantity follows the service": changing an email item's quantity updates the service's mailbox count, and the reverse, in one action.

## 06.4 Existing contracts: migration and classification

- [ ] **LEG-01** Migration (`architecture.md` section 12, steps 5 and 6): one legacy service and one item per client contract. Status from the contract, `activated_on` from `starts_on`. The migration aborts if any contract amount differs before and after. No row of `dues`, `payments` or `account_entries` changes (checked by a checksum in the test on a production copy).
- [ ] **LEG-02** Classification screen (`catalog.manage`): one row per legacy service with client, amount, cycle and anchor date. Per row: catalog type, name (prefilled "type – client"), hostname or identifier. Bulk save. Each saved row clears `is_legacy` and writes `service.changed`.
- [ ] **LEG-03** "This contract covers several services" on a row: split into several services, each with its own item. The item amounts must add up to the contract amount, or saving is refused.
- [ ] **LEG-04** The Data quality page lists remaining legacy services and contract lines without a service.
- [ ] **LEG-05** Drop `clients.contact` once CTC-04 is verified in production.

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
