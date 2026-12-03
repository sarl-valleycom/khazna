# Phase 09: Support and operations

| | |
|---|---|
| Effort | 3 weeks |
| Depends on | 06 (services), 07 (monitors and deadlines open tickets) |
| Outcome | Every request from a client, every incident and every maintenance task is a ticket with an owner and a target time. Time spent is recorded per client and service. Maintenance plans show hours used against hours included. Every release of an app or site is on record |
| Requirement IDs | TKT-01..10, TIM-01..03, MNT-01..04, WAR-01..03, REL-01..05 |

Scope boundary: tickets are for **client-facing work** (support, incidents, change requests, maintenance). Development tasks inside a project stay in GitHub or Trello; a ticket can link to them (`external_url`). Khazna does not become a sprint board.

---

## 09.1 Tickets

- [ ] **TKT-01** `tickets` and `ticket_comments` tables. Reference `T-2027-0001`, numbered per year from a locked sequence row.
- [ ] **TKT-02** Create from the client page, the service page, the Today page and a global "+" button. Required: client, subject. Optional: service, contact, type, priority (default `normal`), channel, description, assigned person. "Paste a WhatsApp message" fills the description and sets the channel.
- [ ] **TKT-03** Statuses as in `architecture.md` 4.3. `first_response_at` is set when the ticket first leaves `new`.
- [ ] **TKT-04** Target times per priority in settings, counted on the company work calendar (work days setting plus the holidays from phase 04). Defaults:

  | Priority | First response | Resolution |
  |---|---|---|
  | urgent | 2 working hours | 1 working day |
  | high | 4 working hours | 2 working days |
  | normal | 1 working day | 5 working days |
  | low | 2 working days | 10 working days |

- [ ] **TKT-05** Views: My tickets, Unassigned, Waiting for client, At risk (less than 25% of the target time left, or past it), All open. Tickets tab on the client and service pages.
- [ ] **TKT-06** Timeline: `ticket.opened`, `ticket.resolved`, `ticket.reopened`. Comments are not timeline events. Comments are internal by default (`is_internal`), ready for a future client portal.
- [ ] **TKT-07** `tickets:auto-close` closes tickets resolved for 7 days. A client reply within those 7 days reopens the ticket.
- [ ] **TKT-08** Automatic tickets, each linked to its source and never duplicated while one is open:
  - a monitor goes down → `incident`, priority `high`, assigned to the service's person;
  - a registry, hosting or store-membership deadline reaches 30 days → `renewal_task`, assigned to the deadline's person. Handling the deadline resolves the ticket.
- [ ] **TKT-09** Attachments on tickets and comments (screenshots), through the shared attachments table.
- [ ] **TKT-10** `external_url` to link a GitHub or Trello issue.

## 09.2 Time

- [ ] **TIM-01** `time_entries` table. Log time from a ticket (a start/stop timer in the browser, or minutes typed in) or on its own (client, optional service, description).
- [ ] **TIM-02** Weekly timesheet: each user sees and edits their own entries for 7 days; the owner sees and edits all.
- [ ] **TIM-03** Report: minutes per client, service, ticket type and person, per month; billable and non-billable; Excel export.

## 09.3 Maintenance plans

- [ ] **MNT-01** `contract_items.included_minutes`: minutes included per billing period for the covered service.
- [ ] **MNT-02** Usage meter on the service and client pages: minutes logged in the current period on that service against the minutes included. Amber at 80%, red at 100%.
- [ ] **MNT-03** Overage: at the end of a period (or on demand) Khazna proposes to bill the extra minutes at the hourly rate (a setting, overridable per item). On confirmation (`billing.manage`) it creates a manual due and writes its events. Technicians see minutes, never the amount.
- [ ] **MNT-04** Monthly service report per client (PDF, in the client's language): tickets resolved, releases, uptime of monitored services, time used against included. It shows the client what they pay for, which is the best argument at renewal time.

## 09.4 Warranty

- [ ] **WAR-01** `warranty_until` is set on activation from the catalog's warranty months, and can be edited.
- [ ] **WAR-02** Tickets on a service under warranty are marked `under_warranty` and non-billable by default. The service page shows "Under warranty until …".
- [ ] **WAR-03** 30 days before a warranty ends, the account manager is notified. Phase 10 turns this into a maintenance-plan opportunity.

## 09.5 Releases

- [ ] **REL-01** `releases` table. Record a release from the service page: version, build, channel, status, notes, linked tickets.
- [ ] **REL-02** Store review for app channels: `submitted → in_review → live` or `rejected` (with the reason). A rejection opens a `bug` ticket with priority `high`.
- [ ] **REL-03** A `live` release updates the service's current version and last release date.
- [ ] **REL-04** Timeline: `release.live`, `release.rejected`. Linked tickets get a "Released in v…" comment and an offer to resolve them.
- [ ] **REL-05** Releases tab on the service page and a "Recent releases" list across all services.

---

## Acceptance scenarios

1. A pasted WhatsApp message becomes ticket `T-2027-0001` with channel `whatsapp`, assigned, with target times computed on the work calendar (a public holiday is skipped).
2. A ticket with less than a quarter of its target time left appears under "At risk".
3. A monitor goes down: one incident ticket opens. A second failure while it is open does not open another one.
4. 90 minutes logged on a ticket for a service whose plan includes 300 minutes: the meter reads 30%.
5. 360 minutes used of 300: the overage proposal is 60 minutes at the hourly rate. On confirmation a manual due exists and the timeline shows it to finance; the technician sees only the minutes.
6. A ticket on a service under warranty is non-billable by default.
7. An iOS release is rejected: a `bug` ticket opens. The next build goes live: the service's version is updated and `release.live` is on the timeline.
8. The monthly service report for a maintenance client lists its resolved tickets, releases, uptime and time used.

## Exit checklist

- [ ] For two weeks, every client request reached a ticket (spot-check WhatsApp against Khazna).
- [ ] Every technician logs time daily.
- [ ] Maintenance clients have `included_minutes` set on their contract lines.

## Open questions

| # | Question | Default |
|---|---|---|
| 1 | Target times per priority | As in TKT-04 |
| 2 | Hourly rate for overage | One company rate in settings |
| 3 | Is time logging required for everyone? | Required on tickets of maintenance clients, encouraged elsewhere |
| 4 | Language of the monthly service report | The client's preferred language |
