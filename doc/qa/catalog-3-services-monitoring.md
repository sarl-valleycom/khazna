# QA Catalog C: Services, Catalog, Deadlines, Monitors, Suspensions

Source: code at `main` (9847aa5). Paths relative to repo root. Read-only derivation.

## 0. Ground rules for this area

### Roles to capabilities (app/Enums/Role.php:31-63)

| Capability | owner | finance | account_manager | technical |
|---|:-:|:-:|:-:|:-:|
| services.view | Y | Y | Y | Y |
| services.create | Y | - | Y | Y |
| services.manage (edit, status, assign, replace, deadlines, monitors) | Y | - | - | Y |
| catalog.manage (catalog, classify) | Y | - | - | - |
| billing.view (amounts) | Y | Y | Y | **-** |
| billing.manage | Y | Y | - | - |
| insights.margin (service cost) | Y | - | - | - |
| clients.manage (file delete, file upload via client) | Y | Y | Y | - |
| notes.manage (add notes) | Y | Y | Y | Y |

- Frontend flag path: `page.props.auth.user.abilities['<capability>']` (HandleInertiaRequests.php:68-80 builds it, UserData puts it under `auth.user.abilities`). **It is not `auth.can`.** Automation should read `auth.user.abilities`.
- Sidebar uses `ability:` on each item (resources/js/components/AppSidebar.vue:122-176).
- The owner gets access because it holds every capability (Role.php:34). ServicePolicy does **not** extend BasePolicy (app/Policies/ServicePolicy.php:10), so it has no owner bypass.
- Toasts: flash `success|error|warning|info` turn into toasts (resources/js/components/kit/Toast.vue:20-33).
- FormDialog shows server errors inline for fields listed in `inline-fields`. It shows any other error key as red text under the fields (components/kit/FormDialog.vue:58-64, 101-107). Errors disappear on the first edit.

### Routes in scope (routes/web.php; all inside `auth`, `verified`)

| Line | Method / URI | Name | Server gate |
|---|---|---|---|
| 143 | GET /services | services.index | ServicePolicy::viewAny = services.view |
| 144 | GET /services/export | services.export | viewAny |
| 145 | GET /services/options | services.options | viewAny (JSON) |
| 146 | GET /services/classify | services.classify | ServicePolicy::classify = catalog.manage |
| 147 | POST /services/classify | services.classify.store | classify |
| 148 | POST /clients/{client}/services | services.store | create (services.create) + ClientPolicy view |
| 149 | GET /services/{service} | services.show | view = services.view AND client exists (ServicePolicy.php:17-20) |
| 150 | PATCH /services/{service} | services.update | update = services.manage AND client exists |
| 151 | POST /services/{service}/status | services.status | update |
| 152 | POST /services/{service}/replace | services.replace | update AND create |
| 153 | POST /services/{service}/assign | services.assign | update |
| 154 | POST /services/{service}/notes | services.notes.store | view + ClientPolicy::annotate (notes.manage) |
| 155 | POST /services/{service}/deadlines | services.deadlines.store | update |
| 156 | GET /deadlines | deadlines.index | abort_unless services.view (DeadlineController.php:30) |
| 157 | GET /monitors | monitors.index | abort_unless services.view (MonitorIndexController.php:19) |
| 158 | GET /services/non-payment | services.suspensions | `can:view-billing` middleware + abort_unless billing.view (SuspensionController.php:18) |
| 159 | POST /services/{service}/monitors | services.monitors.defaults | update |
| 160 | PATCH /monitors/{monitor} | monitors.update | update on its service |
| 161 | POST /monitors/{monitor}/check | monitors.check | update; **throttle 10/min** |
| 162 | PATCH /deadlines/{deadline} | deadlines.update | update on its service. **No UI calls this** (see R1) |
| 163 | POST /deadlines/{deadline}/handle | deadlines.handle | update on its service |
| 164 | POST /deadlines/{deadline}/dismiss | deadlines.dismiss | update on its service |
| 165 | POST /services/{service}/attachments | services.attachments.store | view + (update service OR update client) |
| 176-179 | GET/POST /catalog, PATCH /catalog/{id}, POST /catalog/{id}/move | catalog.* | ServiceTypePolicy = catalog.manage |

Without the capability the server answers **403**. A missing id answers **404** (route model binding). A service whose client was soft-deleted answers **403** on show, update and status, because the policy requires `client()->exists()`.

---

## 1. Services list: `services/Index.vue`

**Who:** services.view (all four roles). Sidebar "Services" item needs `services.view` (AppSidebar.vue:122-127). Controller: ServiceController.php:66-92.

| Element | Shown when | Hidden / disabled when | What it does |
|---|---|---|---|
| "My services" button (Index.vue:64-69) | always | - | Toggles `?assigned=me`. The button uses variant `default` while that filter is on |
| "Export to Excel" (Index.vue:70) | always | disabled while downloading ("Preparing…") | GET /services/export plus the current query string (ExportButton.vue:24-28). Downloads `khazna-services-YYYY-MM-DD.xlsx`. 18 columns, **no amounts** (ServicesExport.php:53). The export ignores paging and contains every matching row |
| Legacy banner (Index.vue:74-103) | `legacyCount > 0`. The count covers every legacy service and ignores the filters (ServiceController.php:89) | count = 0 | Text: "N service(s) brought over from old contracts still say 'Legacy subscription'." |
| └ "Classify them" link | `canClassify` (catalog.manage, owner) (Index.vue:87-94) | others | Goes to /services/classify |
| └ "Show them" / "Show all" | NOT canClassify (Index.vue:95-102) | owner | Toggles `?legacy=1` |
| Search (Index.vue:105-108) | always | - | `?q=`. Matches name, reference, hostname (normalized, so `https://www.Example.dz` finds `example.dz`), identifier, client name and **client code** (ServiceIndexQuery.php:85-97) |
| Status select (Index.vue:111-133) | always | - | Default "Running or on the way" means every status except ended (ServiceFiltersData.php:39, ServiceIndexQuery.php:32). "Any status" sends `status=all`. Single-status options: Not started / In progress / Live / Suspended / Ended. An invalid `?status=foo` silently becomes "any status" (ServiceFiltersData.php:50) |
| Kind select | always | - | `?kind=`, values from the ServiceKind enum |
| "Looked after by" select | always | - | Options: Anyone / Me / Nobody / each active user |
| "Managed by" select | always | - | Us / Client / Third party |
| Supplier select (Index.vue:193-213) | `suppliers.length > 0` | no suppliers | `?supplier=id` |
| "From old contracts only" checkbox | always | - | `?legacy=1` |
| Column Service (Index.vue:243-258) | always | - | Link to /services/{id}, with reference and hostname or identifier underneath |
| Column Client | always | - | Link to /clients/{id}?tab=services |
| Column Kind + "to classify" | "to classify" only when `isLegacy` | - | - |
| Column Status badge + end-reason line | end-reason line only when `endReasonLabel` is set | - | - |
| Column "Looked after by" | always | - | Shows "Nobody" (muted) when unassigned |
| Column "Paid through" | always, **all roles, technical included** (allowed by doc 06 BIL-06 and scenario 6) | - | Shows a date or "–" |
| Sort | Columns name, client, kind and status are sortable | assignee and paidThrough are not | Server also accepts `reference` (ServiceFiltersData.php:15) |
| Empty state | 0 rows | - | "No services here" / "Services are added from a client's page, in its Services tab." |

Amounts: none on this page or in the export. ServiceRowData.php:12 guarantees this.

---

## 2. Service page: `services/Show.vue`

**Who:** services.view, and the client must exist (403 otherwise). Controller: ServiceController.php:94-197.
Key server flags: `abilities.update` = services.manage (owner, technical). `abilities.annotate` = notes.manage (all). `abilities.upload` = update service OR clients.manage (all four roles). `abilities.classify` = catalog.manage (ServiceShowData.php:107-112). `canSeeMoney` = billing.view.

### 2a. Header and summary

| Element | Shown when | Hidden when | What it does |
|---|---|---|---|
| Transition buttons (Show.vue:262-269) | `transitions` non-empty. That happens only if can('update') (ServiceController.php:134-140), and the list depends on the status (§3) | finance, AM, or a client that no longer exists → `[]` | Opens ServiceStatusDialog. "End" uses the outline variant; the others use the default variant |
| "Replace" (Show.vue:270-276) | `abilities.update && form !== null && status !== 'ended'` (Show.vue:248-253) | ended, or no update right | Opens ServiceFormDialog in replace mode. The server also requires services.create (ServiceController.php:298). The UI does not check that, but every role with manage also has create |
| "Edit" (Show.vue:277-283) | `abilities.update && form` | otherwise | Opens ServiceFormDialog in edit mode. **Shown even on ended services** |
| Meta line | always | - | Reference, status badge, "kind · product", "for <client link>", hostname, identifier label + value |
| "Looked after by" (Show.vue:321-342) | Select when `abilities.update`; text otherwise | - | `onchange` posts POST /services/{id}/assign `{user_id\|null}` at once, **with no confirmation**. Toast "Service assigned." Validation: `user_id` nullable, an existing **active** user (ServiceController.php:323-325). Choosing the same person is a no-op with no timeline event (AssignService.php:21-23) |
| "Managed by" card | always | - | Label, plus "with <supplier>" when a supplier is set |
| "Paid through" card (Show.vue:353-364) | always (all roles) | - | Shows a date, or "No period paid yet" (billing rows exist), or "Not billed" |
| "Warranty" card | always | - | Shows "Until d", "Ended d" or "None" |
| Legacy banner (Show.vue:377-393) | `service.isLegacy` | - | Its "Classify" link appears only with `abilities.classify` |
| Scheduled-end banner (Show.vue:395-403) | `scheduled_end_on` is set and status ≠ ended (ServiceController.php:187-190) | - | "Ends on <d> (<reason>): the client declined the renewal. It stays live until then." |
| Mismatch alert(s) (Show.vue:405-412) | `Mismatch::find` is non-empty (DL-05) | - | "Client paid through <d>, but the domain expires at the registrar on <d>." (Mismatch.php:32). No amount; shown to the technical role too |
| "Replaced by →" / "Took over from" | `replacedBy` / `replaces` | - | Links to the other service |
| Tabs (Show.vue:105-115) | always: Overview, Monitors (n), Timeline, Notes (n), Files (n), Credentials (n) | - | `?tab=` deep link; an invalid value falls back to overview (Show.vue:117-127) |

Deep links handled on mount (Show.vue:169-182):
- `?deadline=<kind>` opens Add deadline with that kind, **only if** `abilities.update`. Others get nothing and no message.
- `?suspend=non_payment` opens the Suspend dialog with the reason prefilled, if a `suspend` transition exists and `suspendReason` is non-null. The server sets `suspendReason` only when canManage, the status is active, and the service is a candidate (ServiceController.php:191-193).

### 2b. Overview tab

| Element | Shown when | Hidden when | Notes |
|---|---|---|---|
| Details card | always | - | Shows `detailsDisplay` rows (url, date and list formats), otherwise "No details recorded yet."; then the description |
| "What pays for it" card (Show.vue:510-584) | always | - | One row per contract that has a line for this service (ServiceBillingQuery.php:28-84) |
| └ contract name | always | - | It is a link only if can view the contract (`url`, ServiceBillingQuery.php:78). Technical: plain text |
| └ status badge, cycle label | always | - | |
| └ "no longer on it" | `!row.current` | - | |
| └ `lines` (e.g. "25 × 1 200 DA") | billing.view | **null for technical** (ServiceBillingQuery.php:73) | |
| └ amount | billing.view | **null for technical** (:74-75) | |
| └ "paid through d" | `paidThrough` (all roles) | - | |
| └ "next due d" | billing.view | null for technical (:77) | |
| └ empty state | no rows | - | "Not billed / No contract line points to this service…" |
| "What it costs us" card (Show.vue:586-618) | `cost !== null`, i.e. insights.margin (owner) (ServiceBillingQuery.php:93) | everyone else | Supplier lines, amount and cycle, plus "<yearly> a year" |
| Deadlines card "Add" (Show.vue:627-634) | `abilities.update` | others. **Not gated on status, so it appears on ended services too** | Opens AddDeadlineDialog |
| "No <date label> yet. Enter it" prompts (Show.vue:637-655) | `deadlinePrompts` non-empty: default, non-automatic kinds that are not covered (ServiceController.php:177-181). The "Enter it" button needs `abilities.update` | - | **Computed without a status check**: shown on pending, in-progress and **ended** services (see R6) |
| Pending deadline rows | open or missed deadlines (DeadlineItem, §5) | - | Handled / Dismiss buttons only if `deadline.canManage` (= update AND pending, ServiceDeadlineData.php:78) |
| "No deadline at a provider." | no pending deadlines and no prompts | - | |
| "Handled (n)" disclosure | past deadlines (the last 5 non-pending, ServiceController.php:174) | - | Read-only (canManage false) |
| Key dates | dates that are not null: Ordered / Work started / Live since / Suspended since / Ended, plus "Why it ended" | - | "No dates yet." |
| Status history | always | - | One `<li>` per change: to-label, "· end reason", date "· by", reason text |

### 2c. Other tabs

| Element | Shown when | Hidden when | What it does |
|---|---|---|---|
| Monitors: "Add the usual monitors" banner (Show.vue:775-786) | `canAddMonitors` = canManage AND status ≠ ended AND a default kind with a target is missing (ServiceController.php:185-186) | otherwise | POST /services/{id}/monitors. Toast "One monitor added." / ":count monitors added." / "No monitor to add: give the service its address first." |
| Monitor cards | monitors exist | - | See §7 (MonitorCard) |
| Monitors empty | none | - | "No monitor / Websites, hosting, email and domains get their checks when they go live." |
| Timeline | tab active | - | ClientTimeline filtered on this service. The category list drops **Billing** without billing.view (ServiceController.php:166-169), and the server filters the audience in SQL (ClientTimelineQuery.php:19-20) |
| Notes: "How it is set up" + "Note" buttons (Show.vue:816-823) | `abilities.annotate` (notes.manage, all roles) | - | Open NoteDialog: kind (Note / How it is set up / Decision / Warning), body, "Pin it on the overview". POST /services/{id}/notes. Validation: kind is a NoteKind enum value (required), body required max 20000, pinned boolean. Toast "Saved." |
| Runbook card | always | - | Empty text "Where it runs, how to deploy it…" |
| Notes card | `notes.length > 0` | - | |
| Note trash icon (Show.vue:846-853, 884-892) | `note.abilities.delete` = **owner only** (NotePolicy.php:22-25) | others | DELETE /notes/{id}, **with no confirmation** |
| Files upload card (Show.vue:899-936) | `abilities.upload` (owner, finance, AM, technical) | - | FileInput (pdf, images, Office, txt, csv, zip; client hint 20 MB) plus a kind select. POST multipart. Toast "File added." The Upload button is disabled with no file or while processing |
| File download | always | - | GET /attachments/{id} |
| File remove (Show.vue:974-983) | `file.canDelete` = clients.manage (owner, finance, AM; **not technical**) | technical | DELETE /attachments/{id}, **with no confirmation** |
| Files empty | none | - | "No files yet…" |
| Credentials tab | always; the label shows a count | - | CredentialsPanel (vault catalog). Without vault.use only a count is shown |

---

## 3. Service status state machine

Server source of truth: ServiceTransition::allowedFrom (app/Enums/ServiceTransition.php:41-51), enforced under lock in ChangeServiceStatus.php:78-80. Buttons appear in enum order. **Who:** services.manage AND the client exists, i.e. owner and technical. Finance and AM see no buttons, and a direct POST gets a 403 (ServiceController.php:259).

| From (label) | Buttons shown (label → target) | Plus | Required input |
|---|---|---|---|
| pending ("Not started") | Start work → in_progress; Mark as live → active; End → ended | Replace, Edit | - |
| in_progress ("In progress") | Mark as live → active; End → ended | Replace, Edit | - |
| active ("Live") | Suspend → suspended; End → ended | Replace, Edit | Suspend needs a reason |
| suspended | Resume → active; End → ended | Replace, Edit | - |
| ended | Reactivate → active | Edit only (Replace hidden) | Reactivate needs a reason |

This matches architecture.md §4.1 and doc 06 SVC-05. `ServiceStatus::canTransitionTo` (ServiceStatus.php:39-48) is never called for services; only ServiceTransition is used.

Server checks, in order (ChangeServiceStatus.php:52-99):
1. `effective_on` must be today or earlier (Algiers time). Error: "This date cannot be in the future."
2. Suspend and Reactivate need a non-blank reason. Error: "Say why."
3. End needs `end_reason`, and "replaced" is refused here. Errors: "Choose why the service ends." / 'Use "Replace" to end a service in favour of a new one.'
4. The transition must be allowed from the current status. Error: "A service that is <status> cannot do that." (key `transition`, shown as a general dialog error)
5. The date must not be before the last status change. Error: "Its last change was on d M Y. Choose that date or a later one." Exception: the first step after a bare pending order moves `ordered_on` back instead.

Side effects:
- **Start** sets `started_on`.
- **Activate** sets `activated_on`. It also sets `warranty_until`, but only if empty, to date + the product's warranty months. Then ProvisionService creates the default deadlines (from the dialog's dates) and monitors.
- **Suspend** sets `suspended_on`.
- **Resume** clears `suspended_on`.
- **End** sets `ended_on`, `end_reason` and `replaced_by`, and clears the scheduled end. It **closes every pending deadline** ("Closed: the service ended.") and runs EndServiceBilling (unless this is a replace).
- **Reactivate** clears the ended, suspended and end-reason fields and sets `activated_on`, then provisions again.
- Every transition writes a history row and one timeline event, then refreshes the client lifecycle.

Success toast (ServiceController.php:283-291) is "Service updated." plus whichever of these apply:
- "Its credential was removed." / "Its N credentials were removed."
- "Its contract was canceled." / "N contracts were canceled."
- "It no longer appears on its contract; dues generated before today keep their amount and can be adjusted on the contract."
- "Its billing was left as it is: check the contract."

### ServiceStatusDialog fields (components/services/ServiceStatusDialog.vue; rules in ServiceStatusRequest.php:29-44)

| Field | Shown when | UI | Server rule |
|---|---|---|---|
| Date ("Work started on" / "Live since" / "Suspended on" / "Back on" / "Ended on") | always | DateInput, max = **browser** today, default today | nullable, Y-m-d, ≤ today (Africa/Algiers); null means today |
| "Why it ends" select | End | Placeholder "Choose a reason" (disabled). Every reason except Replaced (ServiceController.php:141-144) | required_if transition=end; ServiceEndReason enum except replaced |
| Provider date per prompt "(if known)" | Activate or Reactivate, when `deadlinePrompts` is non-empty | DateInput | `deadlines` is an array keyed by DeadlineKind; each value nullable Y-m-d |
| "Why" / "Note (optional)" | always; the label is "Why" when `needsReason` (suspend, reactivate) | textarea | nullable, max 1000; required in practice for suspend and reactivate (action) |
| "Its billing is left as it is: someone with access to contracts decides…" | End, without billing.view, with any running contract | info | - |
| "Cancel <contract names> too" checkbox (default checked) | End, with billing.view, with ≥1 running contract where this service is the only paying line | checkbox | `cancel_contract` boolean, default true. Applied only if the actor can `changeStatus` the contract (EndServiceBilling.php:67) |
| "Its line is removed from <names>…" | End, with billing.view, with shared contracts | info | line ended and amount re-synced, if can update the contract (EndServiceBilling.php:77-98) |
| Credentials fieldset Keep / Remove now (default Keep) | End, when `credentialsCount > 0` (count is passed only when `vault.canUse`) | radio | `credentials` in keep,remove. Removal happens only if the actor has vault.use (ServiceController.php:265-267) |
| Submit button | - | Label = the transition's label; "Working…" while processing | - |

On success the dialog closes and the success toast appears. Inline errors are shown for `effective_on`, `reason` and `end_reason`. Other errors (`transition`, `deadlines.*` when no prompt is shown, `credentials`) appear at the bottom.

---

## 4. Service form: create / edit / replace (components/services/ServiceFormDialog.vue)

Entry points: create comes from the client page (ClientServices, POST /clients/{id}/services); Edit and Replace come from Show. Rules: ServiceRequest.php:38-71, plus ServiceAttributes and CreateService.

| Field | Create | Edit | Replace | Rule (server) |
|---|---|---|---|---|
| Product (service_type_id) | required; active types only | sometimes; **same kind only**, and it keeps the current type even if inactive (Vue:86-102) | required; any kind | exists. Inactive → "This product is no longer offered. Choose another one." Different kind on edit → "A service keeps its kind: choose a product of the same kind." |
| Name | optional; placeholder is the suggestion ("Left empty, it is named …") | optional; emptied → suggestion | optional | nullable, max 255 |
| Domain (hostname) | when the kind uses a hostname | same | same | nullable, max 255, normalized. Errors: "Enter a domain such as example.dz." / "This kind of service has no domain." |
| Identifier | when the kind has `identifierLabel` | same | same | Android: "A package name looks like com.example.app."; iOS: "A bundle ID looks like com.example.app." |
| Managed by | default "us" | prefilled | prefilled | sometimes, ManagedBy enum |
| Supplier | prefilled from the product's default | prefilled | prefilled | nullable, exists, not deleted |
| "Where it stands" (status) | Not started / In progress / Live (default Live) | **prohibited** (hidden) | shown | required (create and replace), in pending, in_progress, active |
| Since ("Ordered on" / "Work started on" / "Live since") | optional; max today | prohibited | default today | nullable, Y-m-d, ≤ today: "This date cannot be in the future." In replace, this date **also ends the old service** (ReplaceService.php:46) |
| Provider dates "(if known)" | status = Live and the kind has prompts | prohibited | same as create | `deadlines` keyed by DeadlineKind, each Y-m-d nullable |
| "Under warranty until" | - | edit only | - | nullable, Y-m-d |
| Kind details section | when the kind has fields | same | same | validated by the kind's Data class; unknown keys are refused |
| "Bill the new number of mailboxes" checkbox (default on) | - | email, and `mailbox_count` changed. **Shown to every editor, technical included** (Vue:135-141, 545-563) | - | `sync_billing` boolean. The server applies it only to contracts the actor can update (UpdateService.php:92-94) |
| "Move its billing to the new service" checkbox (default on) | - | - | replace; **shown to everyone** (Vue:565-584) | `move_billing` boolean; prohibited outside replace. The server moves only contracts the actor can update (ReplaceService.php:62-64) |
| Notes (description) | optional | optional | optional | max 5000 |
| Billing fieldset "What pays for it" | `canBill`: create AND (client contracts the viewer may update, OR may create a contract). **Hidden for technical**: contracts `[]` and canCreateContract false without billing.view (ServiceFormOptions.php:46-48) | prohibited | prohibited | `billing` sometimes, array |
| └ Not billed / Add to a contract of this client / New contract | "Add to…" needs contracts; "New" needs `canCreateContract` | | | `billing.mode` in none,existing,new |
| └ Contract select ("name · from d · cycle · amount") | mode existing | | | required_if existing: "Choose the contract that bills it." Server also: "Choose a running contract of this client." / "A project's amount is fixed by its milestones…" |
| └ Quantity / "<unit>s" | mode ≠ none; follows mailbox_count for email | | | integer 1..100000 |
| └ Price (per unit) + "<total> in total" | mode ≠ none; prefilled from the catalog (null for non-billing) | | | required when billed: "Enter the price."; integer ≥ 1 |
| └ Billed cycle / First period starts / Auto-renew | mode new | | | cycle required_if new ("Choose how often it is billed."), in monthly,quarterly,yearly; starts_on required_if new; auto_renew boolean |

Success toasts:
- Create: "Service added." and a redirect to the new service page.
- Edit: "Service updated." Or "Service updated. The billed quantity follows the new mailbox count." when a contract was amended.
- Replace: "Service replaced." and a redirect to the successor.

A forged billing mode from a technical user is refused with 403 (ServiceController.php:395, 401).

---

## 5. Deadlines page: `deadlines/Index.vue` (and DeadlineItem on the service page)

**Who:** services.view (all four roles). Sidebar "Deadlines" item with `badge = counts.deadlines` (AppSidebar.vue:128-134). Controller: DeadlineController.php:27-73. Rows are pending (open or missed) deadlines of live services whose client exists (DeadlineQuery.php:36-50; ServiceDeadline::scopeOfLiveServices:96-99). At most **500 rows** per tab (DeadlineController.php:52). The tab counts have no such limit.

| Element | Shown when | Hidden when | What it does |
|---|---|---|---|
| Kind / Person / Client selects (Index.vue:69-115) | always | - | `?kind`, `?user`, `?client`. Person matches the deadline's assignee, or the service's assignee when the deadline has none. Client options are clients with live services |
| Tabs with counts (FilterBar) | always: Overdue, Within 7 days, Within 30 days, Within 90 days, Missing dates (DeadlineQuery.php:24-30) | - | `?tab=`. Default: the first non-empty of overdue, week, month, quarter; otherwise month (DeadlineController.php:40-43) |
| Tab windows | overdue: due < today; week: today..+7; month: +8..+30; quarter: +31..+90 (DeadlineQuery.php:56-66) | - | Anything due after +90 days is not listed |
| Missing tab rows (Index.vue:125-158) | tab=missing. Services with status **active** only (DeadlineQuery.php:139) lacking a non-automatic default kind (a kind dismissed since go-live counts as covered) | - | Service and client links, plus the "Enter the <date label>" link to `/services/{id}?deadline=<kind>`. **Shown to finance and AM too, but the dialog opens only with services.manage** (Show.vue:173) |
| Missing empty | 0 | - | "Every live service has its deadlines." |
| Row list | other tabs | - | DeadlineItem, below |
| Empty | 0 rows | - | "Nothing here." |
| `canManage` prop | sent (DeadlineController.php:71) | **unused by the page** | - |

### DeadlineItem (components/deadlines/DeadlineItem.vue)

| Element | Shown when | Notes |
|---|---|---|
| Label · service link · client link | `showService` (true on /deadlines, false on the service page) | - |
| Date + "(today / in N days / N days late)" | relative text only for open or missed | Red when daysLeft < 0; amber when ≤ 7 |
| "· <responsible>" | responsibleName | the deadline's assignee, else the service's |
| "· yearly" | recurs = yearly | - |
| "· from the monitor" | source = monitor | - |
| Status badge | status ≠ open. Destructive for **Missed**; secondary for Handled / Dismissed / Closed | - |
| "Registry says d" badge | `proposedOn` (an RDAP monitor's last read, registry_expiry only) | - |
| handled note | handledNote | - |
| "Handled" + "Dismiss" buttons | `deadline.canManage` = services.manage AND pending (ServiceDeadlineData.php:78; DeadlineController.php:56) | Not shown for finance or AM, nor on past deadlines |

There is **no snooze, edit-date or reassign action** in the UI (see R1).

### Deadline forms

| Dialog | Fields (UI) | Server rules / errors | Success |
|---|---|---|---|
| **Handled** (HandleDeadlineDialog.vue) | "New expiry date": required-looking for yearly, "(optional)" otherwise; prefilled with `proposedOn`; picker `min = dueOn`. "Note (optional)" | `next_on` nullable Y-m-d; `note` max 1000. Yearly with no date → "Enter the new expiry date."; date ≤ due_on → "The new date must be after d M Y."; no longer pending → "This deadline was already handled or dismissed." (HandleDeadline.php:34-47) | Toast "Deadline handled.", or "Handled on N apps of the same Apple team." for store_membership (it handles every pending membership with the same team id, **across clients**, HandleDeadline.php:49-55). A yearly deadline creates the next instance. Timeline `deadline.handled` |
| **Dismiss** (DismissDeadlineDialog.vue) | "Why" textarea (placeholder "The client renews it himself"). Submit is disabled while blank | `reason` required, max 1000; blank → "Say why."; not pending → "This deadline was already handled or dismissed." | Toast "Deadline dismissed." Description says "Nobody will be reminded of it again." |
| **Add a deadline** (AddDeadlineDialog.vue; from Show) | What (kind, default custom or the deep-link kind), Label ("(optional)" unless custom), Date, Repeats (Once / Every year; default yearly unless custom, **set only when the dialog opens**), Who handles it (default "The service's person") | kind is a DeadlineKind (required); label required_if kind=custom, max 255; due_on required Y-m-d (**a past date is allowed and becomes Missed at once**, SaveDeadline.php:37); recurs enum; assigned_to an active user. An existing open deadline of the same kind → "This service already has an open <kind> deadline: correct its date instead." (SaveDeadline.php:27) | Toast "Deadline added." |

---

## 6. Monitors page: `monitors/Index.vue`

**Who:** services.view (all four roles). Sidebar "Monitors" item with `badge = counts.monitors`. Controller: MonitorIndexController.php:17-40. Rows come from `Monitor::active()`, meaning **enabled** monitors on live services whose client exists (Monitor.php:77-80). Ordered down, warning, unknown, up; at most 1000 rows.

| Element | Shown when | Notes |
|---|---|---|
| Tabs: All (no count), Down, Warning, Up, Not checked yet (counts) | always | `?tab=down\|warning\|up\|unknown`; anything invalid means All. Counts exclude disabled monitors |
| Row: service link (`/services/{id}?tab=monitors`), client link, kind label, target (mono), "· detail", "Since <datetime>" (since only if `last_changed_at`) | per monitor | - |
| Status badge | always | up→active (green), warning→warning, down→overdue (red), unknown→pending; the text is the status label |
| Empty | 0 | "No monitor here." |
| Disabled monitors | **never listed here** | They appear only on the service page (greyed, "Disabled") |

There are no actions on this page.

### MonitorCard (service page Monitors tab)

| Element | Shown when | What it does |
|---|---|---|
| Card at 60% opacity + "Disabled" | `!enabled` | - |
| Status badge, detail, 7-day bars (tooltip "d: X of Y checks up"), "N% up over 30 days" (when data exists) | always | - |
| "Checked <dt>" or "Not checked yet", "· status since <dt>", "· first week: no notifications yet" (quiet period) | always / per data | - |
| "Check now" (disabled while running) and "Edit" | `monitor.canManage` = services.manage. **Not gated on the service being live** (ServiceController.php:184) | Check: POST /monitors/{id}/check, throttled to 10 per minute (a 429 beyond that). Toast "Checked: <status>." Edit opens MonitorDialog |

MonitorDialog (MonitorController.php:31-74):

| Field | Rule |
|---|---|
| Checks (target) | required, string, max 255. Free text, **no host restriction** |
| Expected mail hosts / addresses (DNS only) | nullable, max 2000; split on whitespace or commas; empty means learned on the next check. A changed target with unchanged records also means learned |
| How often | required, in {1,5,15,30,60,180,360,720,1440} |
| Enabled | required boolean |

On success: redirect to `/services/{id}?tab=monitors` with toast "Monitor saved." A changed target resets the status to unknown, failures to 0 and the next check to now.

---

## 7. Unpaid services: `services/Suspensions.vue` (/services/non-payment)

**Who:** billing.view (owner, finance, AM), enforced by middleware and controller. **Technical gets 403.** There is no sidebar entry; the page is reached from the Today "suspensions" section (pages/today/Index.vue:406-419).

| Element | Shown when | Notes |
|---|---|---|
| Description "…unpaid for **more than** N days…" (Vue:45) | always | N = setting, default 30. The query actually includes **exactly N** days (`due_on <= today−N`, SuspensionQuery.php:34,41) |
| Row: service link, client link, "Due d, N days unpaid" | Active services with a current line on a contract whose oldest pending or partial **in** due is ≥ N days old (SuspensionQuery.php:31-84). One row per service (the oldest due), most overdue first | - |
| Remaining amount (MoneyText) | every row | Visible only to billing.view roles, which is fine |
| "Suspend…" button | `row.canSuspend` = services.manage (in practice the **owner** only, since finance and AM lack manage) (SuspensionController.php:20) | Links to `/services/{id}?suspend=non_payment`, which opens the Suspend dialog with "Suspended for non-payment: the amount due on dd/mm/yyyy is N days overdue. The service resumes once it is paid." The user still has to confirm |
| Empty | 0 | "No service is that late." |

Nothing is ever suspended automatically. After payment, SUS-02 notifies the owner (outside this UI).

---

## 8. Classify legacy services: `services/Classify.vue`

**Who:** catalog.manage (owner). Others get 403. Linked from the Services list banner and the service legacy banner only when the user may classify. Controller: LegacyServiceController.php.

| Element | Shown when | What it does |
|---|---|---|
| "Save N row(s)" | always; disabled when no row has a product or while processing | POST /services/classify with only the rows whose first part has a product. All or nothing (one transaction). Toast "One service classified." / "N services classified." |
| Row header: client link, reference, "<amount> · <cycle>" or "No running line", "· since d", status, "contract" link | per legacy service of an existing client | **Shows amounts** (gated by catalog.manage, not billing.view) |
| "It covers several services" / "Add a part" | `splittable` = exactly one current line AND status active (Controller:61); disabled at 10 parts | The first split copies the row amount into part 1 |
| Part: Product select ("Not yet" on part 1), Name (placeholder "Type – client" or "Kind – host"), Domain/identifier (disabled when the kind has none) | per part | - |
| Amount + remove (X) | only with ≥2 parts | Removing back to 1 part clears the amount |
| "The parts add up…" / "<money> left to give to a part" / "<money> too much" | ≥2 parts and the row has an amount | live sum check |
| Row errors (red border) | after save errors for that row index | - |
| Empty | 0 rows | "Nothing left to classify…" |

Validation (Controller:75-86 and ClassifyLegacyService):
- rows: 1..500 (message "Choose a product for at least one row.")
- parts: 1..10
- part `service_type_id`: required ("Choose a product from the catalog.")
- name and target: max 255
- amount: int ≥ 1
- Already classified → ":name is already classified."
- Split of a non-running service → "Only a running subscription can be split…"
- More or fewer than one line → "…not billed by exactly one running contract line…"
- Missing part amount → "Give each part its share of the amount."
- Sum mismatch → "The parts add up to X, but the contract line is Y. They must be equal."

---

## 9. Service catalog: `catalog/Index.vue`

**Who:** catalog.manage (owner). Sidebar "Service catalog" item with `ability: catalog.manage`. Others get 403. Controller: CatalogController.php.

| Element | Shown when | What it does |
|---|---|---|
| "New product" | always | Opens the form with kind = domain |
| One card per kind that has entries; "Add" per card | kind has ≥1 entry. Kinds with no entry have **no card** and can only be reached through "New product" | Opens the form with that kind |
| Entry line: name, "inactive" badge (if `!active`), "holds services from old contracts" (legacy), defaults ("<cycle or One-off> · <price per unit> or 'priced per unit' · supplier · N months warranty · K services"), description | per entry | **Prices are shown**; the page is owner-only |
| ↑ / ↓ buttons | always (**never disabled at the ends**) | POST /catalog/{id}/move {up\|down}. No toast. The order is **global across kinds** (ServiceType::scopeOrdered; CatalogController.php:96-113) |
| "Edit" | always | Opens the form prefilled. Kind is disabled; Name is disabled for the legacy entry |
| "Deactivate" / "Activate" | not legacy | PATCH {name, active:!active}, **with no confirmation**. Toast "Catalog updated." A deactivated type stays on its services and leaves the create form (CAT-04) |

Form (ServiceTypeRequest.php:28-46):

| Field | Rule |
|---|---|
| Kind | required on create, ServiceKind; **prohibited on edit** ("The kind of a catalog entry cannot be changed…") |
| Name | required, max 255, unique per kind ("This kind already has a product with that name.") |
| Billed (default_cycle) | nullable, in monthly,quarterly,yearly ("One-off, or it varies" = null) |
| Usual supplier | nullable, existing and not deleted |
| Unit price | nullable, int 0..99999999999999 |
| Per (unit_label) | nullable, max 20 |
| Warranty (months) | nullable, int 0..60 |
| Description | nullable, max 2000 |
| active | sometimes, boolean |

Results:
- Create: "Added to the catalog."
- Edit: "Catalog updated."
- Renaming or activating the legacy entry gives an **error toast**: "This entry holds services brought over from old contracts. It cannot be renamed or offered for new services." (CatalogController.php:79-81). The dialog still closes, because the redirect counts as success.

---

## 10. Renewals logic that touches services (other agent covers renewals/Index.vue)

- A declined renewal schedules the end of the contract's services (`scheduled_end_on`). Show displays the amber "Ends on … the client declined the renewal" banner (Show.vue:395-403).
- The nightly `services:apply-scheduled-ends` (01:45) runs ChangeServiceStatus with a null actor. EndServiceBilling then changes no contract (EndServiceBilling.php:67,77, `$actor?->can` is null).
- Any manual End clears `scheduled_end_on` (ChangeServiceStatus.php:115-116).
- Paid-through dates on Index, Show and the export come from PaidThrough (BIL-05). Scenario: a yearly contract anchored 15 Jun 2026 with that due paid shows "paid through 14 Jun 2027".

---

## 11. QA RISKS (most important first)

| # | Sev | Risk | Where |
|---|---|---|---|
| R1 | High | **The UI cannot edit a deadline's date or assignee.** PATCH /deadlines/{id} exists (DeadlineController.php:92-105, web.php:162), but no Vue file calls it. Adding a second open deadline of the same kind is refused with "…correct its date instead." (SaveDeadline.php:27), which points the user to a non-existent action. Doc 07 notes ("Moved to a new date, it is announced…") assume this action exists. No snooze either (DeadlineItem.vue:105-120) | DeadlineItem.vue, AddDeadlineDialog.vue |
| R2 | High | **Replace by technical (or with "Move billing" unchecked) leaves the contract billing an ENDED service, and the toast says only "Service replaced."** The checkbox shows for everyone (ServiceFormDialog.vue:565-584; description at :308 promises "its billing moves to the new one"). The server skips contracts the actor can't update (ReplaceService.php:62-64), and EndServiceBilling is skipped for replacements (ChangeServiceStatus.php:172) | ServiceController.php:316 |
| R3 | Med-High | **Mailbox count edit by technical**: the "Bill the new number of mailboxes" checkbox is shown (ServiceFormDialog.vue:135-141, 545-563, with no billing check), but UpdateService skips contracts the actor can't update (UpdateService.php:92-94). Billing drifts from the mailbox count with only "Service updated." (ServiceController.php:253). This breaks the BIL-08 invariant without notice | - |
| R4 | Med | **Destructive actions without confirmation**: delete note (Show.vue:205-207, 846-853, 884-892), delete file (Show.vue:219-221, 974-983), catalog Deactivate (catalog/Index.vue:113-119, 229-236), assignee change fires on select change (Show.vue:197-203, 323-329). End, Suspend and Dismiss do have dialogs | - |
| R5 | Med | **Monitor target is an arbitrary URL or host** (MonitorController.php:36). HttpRunner GETs it with no private or loopback block (HttpRunner.php:19). "Check now" reports up/down, HTTP code and error detail. This is an SSRF probe for owner and technical | MonitorCard.vue:112-124 |
| R6 | Med | **Invalid states reachable on ended / non-live services**: "Add" deadline and the "No <date> yet. Enter it" prompts show on ended, pending and in-progress services (Show.vue:627-655; ServiceController.php:177-181 and DefaultDeadlines::for have no status check; DeadlineController::store and SaveDeadline have no status guard). The created deadline is hidden from /deadlines (ofLiveServices) and never notified. Monitor Check now and Edit show on ended services (ServiceController.php:184), and POST /services/{id}/monitors creates monitors on ended services (MonitorController.php:20-29 has no isLive check; only the UI banner checks) | - |
| R7 | Low-Med | **Technical reads billing timing via URL**: `/services/{id}?suspend=non_payment` prefills "the amount due on dd/mm/yyyy is N days overdue" for anyone with manage (ServiceController.php:191-193, no billing.view check). The technical role is barred from /services/non-payment itself. The text is saved into the status history and timeline. No amount figure | SuspensionQuery.php:95-98 |
| R8 | Low | Amounts on Classify (LegacyServiceController.php:56-57; Classify.vue:254-256) and Catalog prices (CatalogController.php:40-41) are gated by catalog.manage, not billing.view. No leak today (owner-only), but it would leak if catalog.manage were ever granted alone. Free-text contract titles show to the technical role in the billing card (ServiceBillingQuery.php:67) | - |
| R9 | Low | Catalog ↑/↓ reorder globally while the UI groups by kind (CatalogController.php:96-113 vs catalog/Index.vue:52-59). At a group boundary the click swaps with another kind's entry, so nothing visibly changes. The buttons are never disabled and there is no toast | catalog/Index.vue:207-222 |
| R10 | Low | Handled dialog date picker `min = dueOn` (HandleDeadlineDialog.vue:66), but the server needs strictly after (HandleDeadline.php:38). Picking the due date itself fails with "The new date must be after …" | - |
| R11 | Low | Suspensions copy says "more than N days" (Suspensions.vue:45), but the query includes exactly N (SuspensionQuery.php:34,41); the doc says "at least" | - |
| R12 | Low | Date defaults and max use the **browser** date (ServiceStatusDialog.vue:42,64; ServiceFormDialog.vue:33), while the server uses Africa/Algiers (ServiceStatusRequest.php:33). Near midnight outside UTC+1 you get "This date cannot be in the future." on the default | - |
| R13 | Low | Missing-dates tab "Enter the …" link shows to finance and AM, but the dialog opens only with services.manage (deadlines/Index.vue:150-155 vs Show.vue:173), so it is a silent dead end. `canManage` prop unused (deadlines/Index.vue:39) | - |
| R14 | Low | Silent caps: /deadlines rows capped at 500 while the counts are uncapped (DeadlineController.php:52); /monitors capped at 1000 and **disabled monitors never listed** (Monitor.php:77-80) | - |
| R15 | Low | Replace: the successor's "since" date also dates the old service's End. If it is before the old service's last change, the `effective_on` error is not inline in the replace form and appears as a bare line under the fields (ServiceFormDialog.vue:320-331; ReplaceService.php:46) | - |
| R16 | Info | AddDeadlineDialog sets Repeats only on open; switching kind afterwards keeps the old value (AddDeadlineDialog.vue:35-36). A past due date silently creates a **Missed** deadline (SaveDeadline.php:37) | - |
| R17 | Info | Apple membership "Handled" handles every pending membership with the same team id across all clients (HandleDeadline.php:49-55). Intended (DL-04); verify the toast count | - |

### Amount-leak checklist for the technical role (expected: no amount anywhere)
- /services list and export: none (ServiceRowData.php:12, ServicesExport.php:16). Paid-through is shown, as allowed by doc 06 scenario 6.
- Show billing card: lines, amount and next due are null (ServiceBillingQuery.php:73-77). Cost card is null (needs insights.margin).
- Service form: the price default is null (ServiceTypeOptionData.php:34), `contracts` is `[]`, and the billing fieldset is hidden (ServiceFormOptions.php:46-48).
- End dialog: generic "billing left as it is" text, no names (ServiceStatusDialog.vue:204-214).
- Timeline: the Billing category is removed and the server filters it (ServiceController.php:169; ClientTimelineQuery.php:19-20).
- /services/non-payment: 403. /catalog and /services/classify: 403.
- Mismatch alert: dates only (Mismatch.php:32).
