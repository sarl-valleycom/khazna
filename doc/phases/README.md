# Khazna: from finance tracker to client and service platform

This folder is the plan for the next stage of Khazna. It says **what** we build, **why**, and **in what order**.

Phases 00 to 04 (foundation, receivables, money out, attendance, exports) are finished and deployed. Their plan files were removed from the working tree; they remain in git history (`git show cd7c224:doc/phases/01-mvp-receivables.md`). The finance core they built (dues, payments, ledger, payroll, attendance) stays as it is. This plan builds on top of it.

For phases 05 and later, the requirements live in these files (IDs like `SVC-03`). `khazna.srs.md` still describes the finance core.

| File | Content |
|---|---|
| `README.md` | Where we are, the product vision, key decisions, roadmap, rules for every phase, open decisions |
| `architecture.md` | Target data model, state machines, the timeline, permissions, jobs, secrets, data migration |
| `05-client-foundation-and-timeline.md` | Quick fixes on today's data, permissions, client profile, contacts, the client timeline, notes and interactions |
| `06-services.md` | Service catalog, services and their lifecycle, linking services to billing, classifying the existing contracts |
| `07-renewals-and-monitoring.md` | Renewal follow-up, technical deadlines, automatic checks, notifications, the Today page |
| `08-credentials-vault.md` | Encrypted storage of client credentials, with access control and an access log |
| `09-support-and-operations.md` | Tickets, time tracking, maintenance plans, warranty, releases |
| `10-growth-and-insights.md` | Opportunities, cross-sell gaps, client health, revenue and profitability |
| `11-invoicing.md` | Quotes, proformas, invoices and credit notes. Starts only after the accountant answers a few questions |

---

## 1. Where we are

### What Khazna does today

- **Clients**: name, one phone, one email, notes. Shared by every office.
- **Contracts**: a billing schedule (amount, cycle, start date) for a client or a supplier. Types: SaaS renewal, custom project (with milestones), recurring cost.
- **Dues, payments, ledger**: every payment lands in a money account. Balances come from append-only ledger entries.
- **Team**: employees, payroll month-close, attendance page with personal codes.
- **Audit log**: field-level changes (spatie activity log), owner only.

### What the production data tells us (dump of 2 Dec 2026)

| Finding | What it means | Fixed in |
|---|---|---|
| 32 clients and 31 contracts. Every contract is a yearly `saas_renewal` | A contract says how much and when, but not **what** we deliver. We cannot tell an email hosting plan from an Android app | 06 |
| 31 of the 32 clients have one of four placeholder phone numbers (`0666 26 26 26` and similar). One client has an email. No client has a contact person | The phone is required by the form, so people typed fake numbers. The data looks complete but isn't. One phone per client is also too little: companies have a manager, an accountant and a technical contact | 05 |
| Contract start dates were edited to the **last renewal date** (for example from 2 Dec 2026 to 2 Jan 2026). One due was canceled with the reason "is already" (paid) | The form has no way to say "this subscription already exists and the current period is paid". People worked around it by changing dates and canceling dues. A canceled due looks like a lost renewal in reports | 05 |
| Two contracts were saved as monthly and then changed to yearly | The default cycle was wrong for these clients. The default should come from what is being sold | 05, 06 |
| `starts_on` is now the renewal anchor, not the date the relationship began | The real history (client since 2019, first website in 2020) is not recorded anywhere | 05 |
| No payments recorded yet; the first renewals fall in December and January | Good timing: the model can change before money starts flowing through it | |
| About 160 audit-log rows, mostly "created" | The audit log records field changes. It is not a readable story of the client relationship | 05 |
| The host limits the number of files per account (deploy commit `cd7c224`) | Attachments, logs and backups on the same server will hit that limit as files grow | 05 |
| The dump sits untracked in the repository folder | It holds password hashes, login-code hashes and real client data. It must never be committed | 05.0 |

---

## 2. Product vision

### The question Khazna must answer in 30 seconds, for any client

> What do we run for this client, what do they pay, what is due next, what happened between us since the beginning, and what should we do next?

Today, the answer is spread across WhatsApp threads, people's memory, spreadsheets and Khazna's dues. The target is one place.

### Outcomes we are building for

1. **Nothing expires by surprise.** No domain, SSL certificate, hosting plan, Apple developer membership or Play Store deadline lapses without someone having been told weeks before.
2. **No renewal slips.** Every renewal is contacted on a schedule, and its result (paid, declined, late) is recorded.
3. **Anyone can pick up any client.** A new team member reads the client page and knows the services, the people, the history and the warnings ("always call the manager, not the accountant").
4. **We know what each service earns.** Revenue, cost and time per service type and per client.
5. **We know where the next sale is.** Clients with a website but no email hosting, apps that need the yearly Android update, delivered projects whose warranty is ending, former clients worth calling back.
6. **Credentials are safe and traceable.** No more passwords in WhatsApp. Every access is logged.

### Build or buy

We build, because the finance core is already in Khazna, the market is specific (DZD, CCP, BaridiMob, WhatsApp, Arabic PDFs, Algerian tax identifiers), and the value comes from one timeline across money, services and support. Splitting this across a CRM, a helpdesk and a billing tool would split the history.

We do **not** build:

| Not built | Instead |
|---|---|
| A developer task tracker (sprints, boards, code review) | Keep GitHub or Trello. A Khazna ticket links to the external issue |
| General accounting (balance sheet, VAT returns) | Export to the accountant (phase 11) |
| An email client | Log the summary of important emails. Automatic capture is in "Later" |
| A marketing tool (campaigns, newsletters) | Out of scope |
| A generic custom-field engine | Each service kind has typed fields. Tags cover the rest |

---

## 3. Key decisions

The details and the rejected options are in `architecture.md`.

| # | Decision | Why |
|---|---|---|
| AD-01 | **A service is separate from its billing.** A *service* is what we deliver and operate (an email domain, an app, a website). A *contract* is how it is paid. A contract has *items*, and each item points to a service | One service lives through several contracts (built under a project contract, then maintained under a yearly one). One contract can bill several services (a website + hosting + email package) as one due |
| AD-02 | **The existing dues, payments and ledger stay unchanged.** A contract's amount becomes the sum of its items, kept in sync by one action | The money engine is tested and in production. Nothing in it needs to know about services |
| AD-03 | **The client timeline is its own append-only table (`client_events`)**, written by every action in the same database transaction | The audit log stores field diffs without business meaning, cannot be backdated, and cannot hide money events from technical staff. A query that unions many tables gets slower and harder to paginate with every new event source |
| AD-04 | **Business time and record time are separate.** Each event has `occurred_at` (when it happened, with a precision of exact, day, month or year) and `created_at` (when it was entered) | The relationship started years before Khazna. We must be able to record "first website delivered, 2020" honestly |
| AD-05 | **History before Khazna goes into a "History (before Khazna)" account** that is excluded from cash figures | Every payment keeps exactly one ledger entry (an existing rule), past payments count in lifetime value and statements, and cash balances stay true |
| AD-06 | **Service kinds are code, service types are data.** `ServiceKind` (domain, hosting, email, website, android_app, ...) decides behavior and fields. The catalog (`service_types`: "Google Workspace", "cPanel email", "VPS") is managed in settings | New products can be added without a deploy. New behavior needs code anyway |
| AD-07 | **Technical deadlines are separate from billing renewals.** A domain's registry expiry, an SSL certificate, an Apple membership are `service_deadlines` | A client can be paid up while the domain expires next week at the registrar. Both must be watched |
| AD-08 | **Permissions move from role checks to capabilities.** Roles map to capabilities in one place. A new `technical` role sees services, tickets and (when granted) credentials, but no amounts | Role checks are spread across 9 files today. Every new module would add more |
| AD-09 | **Credentials are encrypted with their own key**, never sent in page data, revealed one at a time with two-factor authentication, and every reveal is logged | A database dump (like the one in this folder) must never expose a client's password |
| AD-10 | **Insights are explainable rules, not black boxes.** The health score lists its reasons. Opportunities say which signal created them | A small team acts on "late twice this year and no contact in 120 days", not on "score 43" |
| AD-11 | **Nothing that tells the client story is hard-deleted.** Services end with a reason, contacts "leave the company", notes are soft-deleted | The history is the product |
| AD-12 | **Monthly snapshots of key metrics** (`metric_snapshots`, `client_health_snapshots`) | Trends must not change because old data was corrected later |

---

## 4. Roadmap

Effort is a rough estimate for one developer. Revise it after phase 05.

| # | Phase | Depends on | Effort | You can then |
|---|---|---|---|---|
| 05 | Client foundation and timeline | 00–04 | 3 weeks | Open any client and read its people, its money history and its story, including what happened before Khazna |
| 06 | Services | 05 | 3 weeks | See every service of every client, its status and what pays for it |
| 07 | Renewals, deadlines and monitoring | 06 | 2 to 3 weeks | Never miss a renewal or an expiry. Start each day from the Today page |
| 08 | Credentials vault | 06 | 1 to 2 weeks | Stop sharing passwords on WhatsApp |
| 09 | Support and operations | 06, 07 | 3 weeks | Track every request, the time it took and every release |
| 10 | Growth and insights | 07, 09 | 3 weeks | Know which clients are at risk and where the next sales are |
| 11 | Invoicing | 06, accountant's answers | 3 weeks | Issue legal proformas, invoices and credit notes |

```
05 ─> 06 ─┬─> 07 ─> 09 ─> 10
          ├─> 08
          └─> 11  (as soon as the accountant answers; can move before 07 if invoices are urgent)
```

08 does not depend on 07 or 09. Do it right after 07, or between 06 and 07: it is short and removes a real risk.

**First week, before anything else:** section 05.0 (quick fixes on today's data). The first renewals generate their dues in December, so the "paid before Khazna" fix and the backups must be live before then.

---

## 5. Rules that apply to every phase

The finance rules from phases 00–04 still hold. New rules are marked **new**.

### Money
- Amounts are integer centimes in `bigint` columns, handled through `Money`. Never floats.
- The server computes every total. The browser only displays.
- Every operation that changes money runs in a transaction and locks the rows it changes.
- Every movement of money is one ledger entry. Entries are never edited or deleted; a mistake is fixed with an opposite entry.

### Time
- Timestamps in UTC. Calendar dates (`due_on`, `paid_on`, `ended_on`) are `DATE` columns meaning an Algiers date.
- "Today" comes from `AlgerianDate::today()`.
- **new** An event has a business time (`occurred_at` + precision) and a record time (`created_at`). Backfilled history is marked as such in the interface.

### History (new)
- **Every action that changes something a client relationship cares about writes exactly one timeline event**, through `TimelineWriter`, in the same transaction. An action that writes none is listed in the architecture test's allowlist with a reason.
- Client-facing records are never hard-deleted. They end, leave, or are canceled, with a reason.
- Event payloads are snapshots: they must still read correctly after the subject is edited or deleted.

### Security
- Page props are visible in the page source. Never send data a user may not see.
- Every controller action authorizes through a policy, and **new** policies check capabilities, not roles.
- Files live on a private disk and are served through an authorized route.
- An office-restricted user sees and uses only their office's money accounts and the payments made into them. Clients, services and everything else are company-wide.
- **new** Secrets (credential values, auth codes, API keys) never appear in page props, logs, the audit log, timeline payloads, exports, queued job payloads or error reports. They leave the server only through the vault's reveal endpoint.

### Code
- Thin controllers. Business logic in single-purpose Action classes.
- Anything that can run twice must be safe to run twice (generators, backfills, monitors, imports).
- **new** Each service kind's fields are a `spatie/laravel-data` class. No free-form JSON without a schema.
- **new** A legacy column that new forms require stays nullable in the database. The Data quality page lists the gaps.

### Tests
- Money, period, renewal and metric code gets unit tests with hand-computed values.
- Every acceptance scenario in a phase becomes a feature test.
- The capability matrix (role × capability) is one test that fails when a role gains or loses access.
- **new** Every event type has a test that the right action writes it, and that a user without the audience capability cannot see it.

---

## 6. Definition of done

A feature is done when:

1. Its requirement IDs are met and their tests pass.
2. Each role is covered: an unauthorized user gets 403, and no restricted field appears in page props.
3. It writes its timeline events, and they display correctly on the client page.
4. It is checked on desktop and at phone width.
5. Lint, Larastan, `tsc` and tests are green in CI.
6. No lazy-loading or N+1 warnings.

A phase is done when every feature is done, the exit checklist is ticked, and it has run on staging with a copy of production data (anonymized phones and emails).

---

## 7. Open decisions

Each has a default that the plan assumes. Change the default here first, then in the phase file.

| # | Question | Default assumed |
|---|---|---|
| 1 | What exactly are the 31 existing contracts (email, hosting, an app, a SaaS product)? | A 30-minute session with the owner classifies them on the screen built in 06.5 |
| 2 | Do some clients pay one price for several services? | Yes, possible. Contract items support it |
| 3 | Credentials: built-in vault or an external password manager (Bitwarden, 1Password)? | Built-in vault for service logins. "Crown-jewel" accounts (registrar master account, Apple and Google developer accounts, server root) stay in a dedicated password manager with hardware-key 2FA, and Khazna only links to them. See 08 |
| 4 | Who gets the `technical` role, and who gets vault access? | Support and developers get `technical`. Vault access is granted per person by the owner |
| 5 | Is the company under IFU (no VAT on invoices) or the real regime (VAT 19%)? Are legal invoices needed? | Unknown. Phase 11 starts only after the accountant answers |
| 6 | Does Khazna replace the separate CRM for leads? | No, not now. The CRM keeps leads; Khazna starts when a lead is won. Opportunities in Khazna are for existing and former clients |
| 7 | Renewal notice schedule | Yearly: 60, 30, 7 days before, on the day, 7 and 15 days after. Monthly: 7 days before and on the day. Editable in settings |
| 8 | When is a service suspended for non-payment? | Never automatically. Khazna proposes it at 30 days overdue; a person decides |
| 9 | Do automatic checks (SSL, uptime, DNS) run from the shared host? | Yes, every 10 to 30 minutes per check, if the host allows outbound connections. Move them to a small VPS if it does not |
| 10 | Where do attachments and backups live, given the host's file limit? | Backups go off-site from day one (05.0). Attachments start on the private local disk behind `Storage::disk('private')`, and move to an S3-compatible bucket by configuration when they pass about 2,000 files |
| 11 | Costs in USD or EUR (Apple, Google Workspace, hosting abroad) | Record the DZD amount actually paid, and keep the original amount and currency as information |
| 12 | Client code format | `C-0001`, assigned in creation order |
| 13 | Interface language | English (as decided for 00–04). Client-facing messages and PDFs in Arabic, French, English or Mozabite (Tumzabt) per client preference |

---

## 8. Later

Not planned now. Each item has the reason it waits.

| Idea | Why it waits |
|---|---|
| Client portal (services, renewal dates, statements, open tickets, submit a ticket) | High value, but needs a stable services and tickets model first (end of 09). Contacts already have what a portal login needs |
| Bring leads into Khazna and retire the separate CRM | A decision for the business, not a technical need. The `crm_lead_id` link keeps the door open |
| Automatic email capture (a BCC address that files emails on the client timeline) | Needs a mailbox, parsing and spam handling. Manual logging first, to learn what is worth capturing |
| WhatsApp Business API (automatic reminders) | Needs approved templates. Unofficial gateways risk getting the company number banned. Manual `wa.me` links already work |
| Outbound webhooks to n8n on timeline events | Easy once `client_events` exists (it can serve as an outbox). Wait for a concrete automation |
| AI summary of a client ("summarize this relationship") | Sends client data to an external service. Needs an explicit decision on data sharing |
| Merge duplicate clients | Rare with 32 clients. Worth it once imports and CRM sync create duplicates |
| E-signature of quotes and contracts | After invoicing exists |
| Satisfaction survey after a ticket is resolved | After 09, when there is ticket volume |
| Contract PDF generated from a template | After 11 |
| Per-contract SLA (premium support plans) | Global SLA targets first (09) |
| Multi-currency billing | Default 11 above covers costs. No foreign-currency clients known |

---

## 9. Keeping this folder current

- When a decision changes, update section 7 here, then the phase file.
- Tick tasks (`- [ ]` → `- [x]`) as they finish. Add a "Notes" line under a task when the build deviates from the plan.
- Close a phase's open questions before starting the phase.
