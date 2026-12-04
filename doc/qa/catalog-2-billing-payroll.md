# QA catalog B: billing, money, payroll, costs

Derived from code at commit 9847aa5 (main). Paths are relative to the repo root. "O/F/AM/T" = owner / finance / account_manager / technical.

---

## 0. Ground rules (apply to every screen below)

### 0.1 Capabilities that matter here (app/Enums/Role.php:31-63)

| Capability / gate | O | F | AM | T | Defined |
|---|---|---|---|---|---|
| `billing.view` (gate `view-billing`) | Y | Y | Y | - | Role.php:41, AppServiceProvider.php:53 |
| `billing.manage` (= `record-history`, reverse, adjust, settle) | Y | Y | - | - | Role.php:42, DuePolicy.php:43-46, HandleInertiaRequests.php:73 |
| `costs.manage` (suppliers, categories, cost contracts, supplier dues) | Y | Y | - | - | Role.php:43 |
| `money.view` (gates `view-forecast`, `view-reports`) | Y | Y | - | - | Role.php:44, AppServiceProvider.php:51-52 |
| `team.manage` (employees pages, attendance codes) | Y | - | - | - | Owner only (all cases) |
| `services.manage` (end services when a contract is canceled) | Y | - | - | Y | Role.php:61 |
| `view-salaries` | Y | only if `KHAZNA_FINANCE_CAN_VIEW_SALARIES=true` | - | - | User.php:187-191, config/khazna.php:60 |

Office restriction: a user with `office_id` set only sees accounts and payments of that office (Concerns/HasVisibility.php:20-27, Payment.php:97-104, PaymentPolicy.php:37-39). Dashboard, cash report and the monthly PDF force `office = user.office_id` whatever the URL says (DashboardController.php:41, CashReportFilters.php:36, MonthlySummaryPdfController.php:31).

Frontend reads abilities from `page.props.auth.user.abilities['<cap>']` (HandleInertiaRequests.php:68-80).

### 0.2 What data each role is allowed to see
- Salary dues (`employee_id` set) are removed at the query level for anyone without `view-salaries` (Due.php:147-149). DuePolicy and PaymentPolicy refuse them too (DuePolicy.php:82-84, PaymentPolicy.php:32-34).
- AM sees only dues and contracts of live clients: no supplier, expense or deleted-client records (Due.php:160-162, Contract.php:158-160, DuePolicy.php:86-87, ContractPolicy.php:43-47).
- T sees no due or contract at all (Due.php:152-156, Contract.php:151-155).

### 0.3 How the app gives feedback
- A flash `success`/`error` shows as a toast (components/kit/Toast.vue:20-33).
- Validation errors inside a `FormDialog` show in the dialog. The dialog blocks a second submit while it is processing (FormDialog.vue:67-71, 114-123).
- A `router.post/patch/delete` call made outside a form (milestone deliver/request, renewal answer, contract resume, category toggle, attendance code) has **no error display**. A 422 from those calls is silent.
- JSON endpoints (reminders, milestone preview) show `toast.error(<first server message>)` (lib/http.ts:44-48, lib/reminders.ts:31-38).
- A 403 renders Laravel's default error page (shown in Inertia's modal during in-app navigation). There are no custom error pages.

### 0.4 Sidebar (components/AppSidebar.vue; items are filtered at :262-266)
| Item | Ability | Lines | Badge |
|---|---|---|---|
| Dues | billing.view | 81-85 | - |
| Renewals | billing.view | 87-91 | `counts.renewals` (to contact today; null without billing.view, SidebarCounts.php:27) |
| Dashboard | billing.view | 94-98 | - |
| Forecast | money.view | 100-104 | - |
| Cash report | money.view | 106-110 | - |
| Contracts | billing.view | 143-147 | - |
| Employees | team.manage | 155-159 | - |
| Payroll (/payroll/close) | view-salaries | 167-171 | - |
| Suppliers / Categories | costs.manage | 179-188 | - |

### 0.5 Route access matrix
| Route | Server gate | O | F | AM | T (and what happens) |
|---|---|---|---|---|---|
| GET /dues | controller: billing.view, else redirect to `/` (TriageController.php:42-44) | Y | Y | Y | **302 to Today, no message** |
| GET /dues/export | `can:view-billing` (web.php:96); `tab=attention` gives 404 (DuesExportController.php:30) | Y | Y | Y | 403 |
| GET /dashboard | `can:view-billing` (web.php:97) | Y | Y | Y | 403 |
| GET /renewals | `can:view-billing` (web.php:99) + abort_unless (RenewalController.php:43) | Y | Y | Y | 403 |
| POST /renewals/{c}/remind, /answer | view contract; contract with no client gives 404 (RenewalController.php:133-137) | Y | Y | Y | 403 |
| POST /renewals/{c}/decline | + `changeStatus` (RenewalController.php:109) | Y | Y | Y | 403 |
| GET /contracts, /contracts/export | ContractPolicy viewAny = billing.view (ContractController.php:47, ContractsExportController.php:22) | Y | Y | Y | 403 |
| GET /contracts/{id} | view = billing.view AND (billing.manage OR live client) (ContractPolicy.php:43-47) | Y | Y | live-client contracts only, else 403 | 403 |
| GET/POST /contracts/current-periods | `recordHistory` = billing.manage (CurrentPeriodController.php:27,36) | Y | Y | 403 | 403 |
| GET /contracts/{id}/attachment | view contract; file missing gives 404 (ContractController.php:198-206) | Y | Y | Y* | 403 |
| GET/POST /contracts/{id}/past-periods, /past-payments | update contract + recordHistory (ClientHistoryController.php:49-50, 86-87) | Y | Y | 403 | 403 |
| GET /clients/{c}/statement | `can:view-billing` + ClientPolicy view (web.php:138, ClientStatementController.php:22); range over 5 years gives 422 | Y | Y | Y | 403 |
| GET /forecast | `can:view-forecast` = money.view (web.php:275) | Y | Y | 403 | 403 |
| GET /reports/cash, /reports/cash/export, /reports/monthly-summary | `can:view-reports` = money.view (web.php:276-278) | Y | Y | 403 | 403 |
| GET/POST /payroll/close, /payroll/adjustments; POST /employees/{e}/salaries | `can:view-salaries` group (web.php:266-273) | Y | flag only | 403 | 403 |
| GET /employees, /employees/{id}, POST/PATCH | EmployeePolicy = team.manage (EmployeePolicy.php:16-19) | Y | 403 | 403 | 403 |
| GET /employees/{id}/payslip | `viewSalary` = view-salaries only (PayslipController.php:22, EmployeePolicy.php:47-56); no salary that month gives 404 | Y | flag only (**no UI entry point**) | 403 | 403 |
| /suppliers*, /categories* | CostsManage (SupplierPolicy.php:12-15, CategoryPolicy.php:11-14) | Y | Y | 403 | 403 |

---

## 1. Triage: `triage/Index.vue` (GET /dues)

**Access:** see 0.5. T is silently redirected to Today. The page title is "Triage"; the breadcrumb and sidebar say "Dues".

**Data:** open dues only (pending or partial) from `Due::visibleTo` (DueTriageQuery.php:217-225). Tabs are mutually exclusive by Algiers date (DueTriageQuery.php:21-30, 100-106). 25 rows per page (:83).

### 1.1 Page elements
| Element | Shown when | Hidden / disabled when | What it does |
|---|---|---|---|
| Export (Excel) button | tab is not `attention` (Index.vue:80-83) | attention tab | GET /dues/export?{current query}. The file holds exactly the tab's rows (DuesExportController; ExportButton.vue builds the URL from page.url) |
| Tabs Overdue / Today / This week / This month / Needs attention, with counts | always (Index.vue:87-91; TriageController.php:52-71) | - | Sets `?tab=`. Overdue: due_on < today. Today: = today. Week: today < due_on <= end of week (week start comes from the WEEK_START setting). Month: end of week < due_on <= end of month. An invalid tab falls back to `overdue` (TriageFiltersData.php) |
| Direction / Kind / Client selects | always (TriageFilters.vue) | The Kind list omits "Salary" without view-salaries (TriageController.php:109-112) | Sets `?direction=&kind=&client=` and resets the page |
| Hint text | per tab (Index.vue:57-68) | "today" uses the generic hint | Week shows "up to {weekEnd}" |
| Summary "N open · To collect X · To pay Y" | not on the attention tab (`collectCents !== null`, Index.vue:102-123) | "To collect" hidden when 0; "To pay" hidden when 0 | Sums remaining (due - paid) by direction (DueTriageQuery.php:57-58) |
| Attention list (link to /contracts/{id}, client · cycle, reason, amount) | tab = attention and the list is not empty (Index.vue:126-151) | - | Reasons: milestone delivered but not requested; active contract with no further due; ending within 30 days (DueTriageQuery.php:124-174). The amount is always green ("in"), **even for supplier cost contracts** (Index.vue:144-148) |
| Empty: "Nothing needs attention" | attention tab, empty (Index.vue:152-157) | | |
| Due rows (DueRow, show-client, **no cancel/settle/adjust**) | other tabs (Index.vue:160-171) | | see 1.2 |
| Pagination Previous / Next | `last_page > 1` (Index.vue:172-208) | Prev hidden on page 1; Next hidden on the last page | |
| Empty: "Nothing here" | the tab has no rows (Index.vue:210-215) | | |

### 1.2 Due row (components/dues/DueRow.vue + DueActions.vue), shared with contract and client pages
| Element | Shown when | Hidden / disabled | What it does / source |
|---|---|---|---|
| Kind label + badge | always. The badge reads "Overdue" when open and due_on < today, else the status (DueRow.vue:21-26, 35-36; Due.php:201-206) | | |
| "partially paid" | paid > 0 and status not in {paid, canceled} (DueRow.vue:37-46) | | |
| "Due {date}" / "Waiting for delivery" | due_on set / null (milestone) (:49-52) | | |
| Party name | `showClient` (triage). A link only when partyType = client (:53-62) | supplier/employee shown as plain text | /clients/{id} |
| "Postponed N times" + history | postponements exist (:67-92) | | old → new date, reason, user, time |
| Amount (green in / red out) | always (:99-103) | | |
| "{X} remaining" | partial, as above (:104-114) | | |
| "{X} credit" (overpaid) | paid > due (:115-121) | | |
| **Pay** | `abilities.pay` = can see AND open (DueActions.vue:49-56; DuePolicy.php:34-37) | closed dues | opens PayDueDialog (1.3) |
| **Postpone** | `abilities.postpone` = can see AND open (DueActions.vue:57-65; DuePolicy.php:28-31) | | PostponeDueDialog (1.4) |
| **WhatsApp** | `abilities.remind` = direction in AND can see AND open (DueActions.vue:66-76; DuePolicy.php:67-72) | out/salary dues; disabled while the request runs | POST /dues/{id}/reminders (1.5) |
| **Advance** | salary due AND open AND view-salaries (DueActions.vue:77-85; DueRowData.php:83) | | AdjustmentDialog with type=advance, month = due period (DueActions.vue:116-125) (see 8.3) |
| Paid before Khazna | `showCancel` AND billing.manage AND open (DueActions.vue:86-94; DuePolicy.php:48-51) | **always hidden on triage** (`:show-cancel="false"`, Index.vue:169) | 1.6 |
| Adjust | `showCancel` AND billing.manage AND open AND contract due AND not a project (DueActions.vue:95-103; DuePolicy.php:57-64) | hidden on triage | 1.7 |
| Cancel | `showCancel` AND open AND paid = 0 (DueActions.vue:104-112; DuePolicy.php:75-78) | hidden on triage | 1.8 |

### 1.3 Pay dialog (PayDueDialog.vue): POST /dues/{id}/payments
Title "Record payment" (in) or "Pay out" (out) (:126). The description shows the remaining amount.

| Field | Rule (PaymentRequest.php:26-41 + RecordPayment.php) | UI |
|---|---|---|
| amount_cents | required, int, 1..100,000,000,000,000. Above remaining needs `confirm_overpayment` (RecordPayment.php:88-95) | defaults to remaining (:90); warns when larger (:145-148) |
| paid_on | required Y-m-d; **not in the future** (RecordPayment.php:62-66: "The payment date cannot be in the future.") | defaults to today; `max=today` uses the **browser's** clock (:45, :153) |
| account_id | required; must be active, visible (office) and **not** the History account (RecordPayment.php:68-84) | AccountSelect; remembers the client's last account (:58-81); "No account is available to you…" when the list is empty (:170-175) |
| method | cash, ccp, baridimob, bank_transfer, other (historical refused) | :33-39 |
| reference | optional, max 120 | |
| notes | optional, max 1000 | |
| receipt | optional; jpg, png, webp or pdf; 5 MB or less (messages :54-55) | FileInput |
| confirm_overpayment | the checkbox appears only after the server error (:226-239). Submit stays disabled until it is ticked (:130). Changing the amount resets it (:99-108) | |

Errors: "This due is already settled or canceled…" (RecordPayment.php:54-58). Success: toast **"Payment recorded."**, dialog closes (PaymentController.php:26). Side effects: ledger entry; due status recalculated; timeline PaymentRecorded; a renewal due paid in full renews its services (RecordPayment.php:97-141).

### 1.4 Postpone dialog: PATCH /dues/{id}/postpone
- new_due_on: required Y-m-d (PostponeDueRequest.php:20). Server: today or later; must differ from the current date; the due must have a date (PostponeDue.php:36-52). UI `min=today`, default today (PostponeDueDialog.vue:28, 51-55).
- reason: required, max 1000, trimmed and must not be empty (PostponeDue.php:18-24).
- Success: **"Due postponed."** (DueController.php:53). Writes a postponement row, the audit reason and timeline DuePostponed.

### 1.5 WhatsApp reminder: POST /dues/{id}/reminders (JSON)
- The window opens on the click. On success: toast **"Reminder ready. WhatsApp is opening."** (reminders.ts:28).
- No usable phone: toast "This client has no valid phone number, so no WhatsApp reminder can be prepared." (BuildDueReminder.php:42-46).
- Phone order: billing contact, then primary contact, then the client's own phone (:94-112). Message text comes from the REMINDER_TEMPLATE setting and uses the **remaining** amount (:48-62).
- Side effect: a DueReminder row and timeline ReminderSent are written **when the link is built**, whether or not the message is sent (:64-79).

### 1.6 Paid before Khazna (contract and client pages only): POST /dues/{id}/settle-before-khazna
- amount_cents: required, 1..1e14, **no more than remaining** ("At most X remains on this due.", SettleDueBeforeKhazna.php:32-38).
- paid_on: required, today or earlier ("A payment made before Khazna cannot be dated in the future.", SettleBeforeKhaznaRequest.php:22,33). The default is the period start, or today if that is in the future (SettleBeforeKhaznaDialog.vue:36-39).
- notes: optional, max 1000.
- Success: **"Recorded as paid before Khazna."** The payment goes into the History account with method historical and is excluded from balances and reports.

### 1.7 Adjust amount: PATCH /dues/{id}/amount (AdjustDueDialog.vue)
- amount_cents: required, 1..99,999,999,999,999. Must not be below the amount already paid (AdjustDueAmount.php:42).
- reason: required, max 500 (DueController.php:87-90).
- Success: **"Due adjusted."**

### 1.8 Cancel due: PATCH /dues/{id}/cancel (CancelDueDialog.vue)
- reason: required, max 1000. The due must be open and have nothing paid ("This due has payments on it. Reverse them first…", CancelDue.php:20-31).
- Success: **"Due canceled."**

### 1.9 Reversing payments (not on triage; client Show page payment history)
| Element | Shown when | Server | Effect |
|---|---|---|---|
| "Reverse" on PaymentHistoryItem | `payment.canReverse` (PaymentHistoryItem.vue:77-81) = billing.manage AND can see (salary rule plus **office of the account**) AND not reversed (PaymentRowData.php:49; PaymentPolicy.php:17-22, 37-39) | POST /payments/{id}/reverse; reason required, max 1000 ("Enter a reason for reversing this payment.") | Payment marked reversed; an opposite ledger entry dated **today** in the same category; due recalculated (can reopen); timeline PaymentReversed. Toast **"Payment reversed."** A second reversal gives "This payment has already been reversed." (ReversePayment.php:41-45) |
| Receipt link | `hasReceipt` (:63-69) | `view` payment; 404 if the file is missing | opens inline |

---

## 2. Contracts list: `contracts/Index.vue` (GET /contracts)

Access: billing.view (0.5). AM sees only live-client contracts. F and O also see supplier cost contracts (Contract.php:158-160).

| Element | Shown when | Hidden / disabled | What it does |
|---|---|---|---|
| "Periods before Khazna" | `abilities['record-history']` (O, F) (Index.vue:83-91) | AM | link to /contracts/current-periods (§4) |
| Export | always (:92) | | GET /contracts/export?{query} |
| New contract | always (:93-98) | **disabled when there are no clients**, even for a finance user who wants a supplier cost contract | ContractFormDialog (§3.4) |
| "Add a client before creating a contract." | clients = 0 (:102-107) | | |
| Search (client **or supplier** name) + Status filter | always (:109-113; ContractIndexQuery.php:27-33) | | `?q=&status=`; sort by starts_on, amount_cents, status, created_at; 10/25/50 per page (ContractFiltersData.php) |
| Columns: party (link), Amount, Cycle, Period (start – end/"ongoing"), Status badge | always (:41-48, 126-160) | | The amount is always green, **even for outgoing cost contracts** (:136-140) |
| View | always (:163-165) | | |
| Edit | **always, no ability check** (:166-172) | | Dialog **without lines** (amount-only edit). A multi-line contract whose amount changes gets "This contract is billed in several lines or units…" (UpdateContract.php:136-140) |
| Pause / Resume / Cancel | by status, **no ability check** (:173-177) | | §3.3 |
| Empty: "No contracts yet" | no rows (:123-124) | | |

---

## 3. Contract page: `contracts/Show.vue` (GET /contracts/{id})

### 3.1 Elements
| Element | Shown when | Hidden / disabled | What it does |
|---|---|---|---|
| All contracts | always (:80-84) | | |
| Edit | `abilities.update` = can see (Show.vue:85-91; ContractPolicy.php:26-29). **No status check: shown on canceled contracts too** | | ContractFormDialog **with lines** |
| Amount card | always. Always green (:103-108), **even for out contracts** | | |
| Status badge + Pause / Resume / Cancel | `abilities.changeStatus` (:136-141) | | §3.3 |
| Client link or Supplier text | client_id set / not set (:152-168) | | |
| Type · direction, Period, Auto-renew, Created, Notes | always; notes only when set (:169-204) | | |
| Attachment link | `attachmentName` set (:213-222) | "No attachment yet." (:223-225) | GET /contracts/{id}/attachment (inline; 404 if the file is missing) |
| Lines card (service link when service_id is set; negative lines in green; Total) | lines exist (:230-280) | | |
| "Open dues at another amount" + Adjust per due | cycle ≠ once AND due.abilities.adjust (billing.manage) AND due amount ≠ contract amount (:44-52, 282-313) | AM never sees it | AdjustDueDialog pre-filled with the contract amount and the reason "The contract changed after this due was generated." |
| Milestones card | milestones exist (projects) (:315-321) | | §3.2 |
| Dues list (DueRow **with** Cancel, Settle, Adjust) | dues exist (:323-336) | "No dues yet" (:337-342) | §1.2 |

### 3.2 Milestones (components/contracts/MilestonesCard.vue)
| Element | Shown when | What it does |
|---|---|---|
| Rebalance | `canManage` (= abilities.update) AND at least one unpaid, non-canceled milestone (:136-143) | Dialog: mode amount or percent. **Preview** calls POST /contracts/{id}/milestones/preview (JSON); **Save is disabled until a preview exists** (:221). Save calls PUT /contracts/{id}/milestones. Toast "Milestones updated." Rules: 1..50 rows; id, label (max 255), mode in {percent, amount}, value numeric ≥ 0 (MilestonesRequest.php). Paid ("locked") milestones are excluded |
| Mark delivered | `canDeliver` = may manage AND due not canceled AND not delivered (MilestoneData.php:50) | POST …/deliver. Sets delivered_at = today. A delivery-trigger milestone gets due_on = today + MILESTONE_PAYMENT_TERM_DAYS (MarkMilestoneDelivered). Toast "Milestone marked as delivered." |
| Mark as requested | `canRequest` = may manage AND due open AND not requested (MilestoneData.php:51) | POST …/request. Toast "Marked as requested." |
| Server | manageMilestones = can see; contract must be a project, else 404; the milestone must belong to it, else 404 (MilestoneController.php:55-67) | |

### 3.3 Pause / Resume / Cancel (ContractStatusActions.vue): PATCH /contracts/{id}/status
| Button | Shown when | Confirmation | Server effect |
|---|---|---|---|
| Pause | status = active (:68-76) | dialog; reason required | active → paused. Cancels future **unpaid pending** dues, including undated milestones (CancelOpenFutureDues.php). Overdue, today's and part-paid dues stay open |
| Resume | status = paused (:77-85) | **none: one click** | paused → active. Regenerates dues (`revive: true`) or revives milestones (ChangeContractStatus.php) |
| Cancel | status ≠ canceled (:86-95) | dialog; reason required. Checkbox "End {services} too" (default on) only when there are candidate services, which are listed only for services.manage (:121-144; ContractController.php:292-302) | → canceled (terminal, ContractStatus.php canTransitionTo). Future dues canceled; services ended if ticked and `can update service` (EndContractServices.php) |

Rules: status ∈ {active, paused, canceled}; reason required for paused/canceled, max 1000 (ContractStatusRequest.php:22-30). An invalid transition gives "A contract cannot move to that status from where it is now." Toast: "Contract status updated." plus "Its services were ended: …" or "… is still live: end it on its page once it stops." (ContractController.php:189-195).

### 3.4 Contract form (ContractFormDialog.vue): POST /contracts, PATCH /contracts/{id}
| Field | Shown when (line) | Rule (ContractRequest.php:71-135) |
|---|---|---|
| Type | creating AND more than one type offered (:315). AM is never offered "recurring cost" (ContractController.php:239-247) | in {saas_renewal, custom_project, recurring_cost}; fixed on edit. Server: a cost contract without costs.manage gives **403** (ResolveContractAttributes.php:39-41) |
| Client | not a cost contract (:334); disabled when editing | required unless cost; an existing, non-deleted client; cannot change |
| Supplier | cost (:364); disabled when editing | required for a cost contract, else prohibited; cannot change |
| Category | cost (:402). Lists **active** cost categories only | required for a cost contract; must exist, be of kind cost and be **active** |
| Amount | when lines are not used (:391) | required without lines; 1..99,999,999,999,999. A project's amount cannot change on edit ("…rebalancing its milestones") |
| Lines | usesLines (:449) | 1..50; quantity 1..100000; unit amount ±99,999,999,999,999 |
| Title | always (:432) | optional, max 255 |
| Cycle | not a project (:466) | required: monthly, quarterly or yearly (no default: it must be chosen) |
| Starts on | always (:486) | required; for an existing subscription, today or earlier |
| "Existing subscription" toggle + current period | creating AND not a project (:499-543). Options other than "Not paid yet" only with record-history (:102-111, :537) | current_period: prohibited on edit and for projects. Server authorizes recordHistory if it records history (ContractController.php:139-141) |
| Partly-paid amount / paid on | partly_paid (:547-573) | paid_before_cents < total (`lt` rule or the `after()` hook :144-160); paid_before_on today or earlier |
| Ends on | always (:580) | on or after starts_on; for an existing subscription, today or later |
| Milestones | project create (:591) | required, 1..50; label, mode, value ≥ 0, trigger, due_on |
| Auto-renew | not a project (:605) | required boolean (non-project) |
| Notes / Attachment | always (:617, 627) | notes max 5000; attachment jpg, jpeg, png, webp or pdf, 10 MB or less |

Success: create redirects to the contract page, toast **"Contract created."** Update: **"Contract updated."** (ContractController.php:145, 160). An edit that changes start, cycle or end cancels unpaid future dues and regenerates them (active contracts only) (UpdateContract.php:91-95).

---

## 4. Periods before Khazna: `contracts/CurrentPeriods.vue` (GET/POST /contracts/current-periods)
Access: billing.manage (O, F). AM and T get 403. The entry point is shown only with record-history (contracts/Index.vue:83-91).

| Element | Shown when | What it does |
|---|---|---|
| "Mark all paid before Khazna" / "Reset" | rows exist (:106-111) | client-side only |
| Empty: "Nothing to record" | no rows (:114-121) | |
| Per-row select: Decide later / Paid before Khazna / Not paid yet (:50-54, 155-170) | each row | |
| Paid-on date | choice = paid_before_khazna (:172-180) | optional, today or earlier |
| Per-row error | server error keyed `rows.{i}.status` (:76-81, 144) | "This contract is not available to you." or "{party}: …" (CurrentPeriodController.php:51-63) |
| Save N periods | rows exist; **disabled when nothing is chosen or while processing** (:196-203) | rows 1..200; contract_id distinct; status ∈ {paid_before_khazna, unpaid}. One transaction: all rows or none. Toast "One period recorded." / ":count periods recorded." "Not paid yet" creates the due, which is then **overdue** |

---

## 5. Renewals: `renewals/Index.vue` (GET /renewals)
| Element | Shown when | Hidden / disabled | What it does |
|---|---|---|---|
| "Only those to contact today (N)" checkbox | always (:58-68) | | `?contact=1`; the tab becomes "all" (RenewalController.php:51) |
| Tabs Overdue / This month / Next month / Up to 90 days / Declined + counts | not contact-only (:72) | contact-only | With no tab, the first non-empty one opens (RenewalController.php:145-154) |
| Declined list (client link, contract, date, reason/detail, amount, declined at) | tab = declined | "No declined renewals in the last 12 months." | |
| Row: client link, contract link (name + cycle), service links | always | services line only when there are services | |
| "Renews {date}" in red when the date is past | renewalOn < today | | |
| "paid through", "last contact" (or "never") | paidThrough set / always | | |
| State badge (Notified / Confirmed) | stateLabel set | | |
| "Contact today: {step}" badge | toContact | | |
| Amount | always (:217) | | **No `symbol` passed: shows default "DA"** |
| Remind (WhatsApp) | always (RenewalActions.vue:54-63) | disabled while sending | POST /renewals/{c}/remind (JSON). Logs the reminder; sets state Notified if it was empty; reloads rows, tabs and counts (SendRenewalReminder) |
| More → Mark notified / Client confirmed | always (:69-74) | | POST /renewals/{c}/answer with state. **No confirmation, no in-flight guard.** Toast "Marked as notified." / "Renewal confirmed." |
| More → "Client declined…" | `canDecline` = changeStatus (RenewalRowData.php:66) | | DeclineRenewalDialog: reason required (submit disabled until chosen); note required when reason = other, max 1000. Cancels the renewal due (**fails if the due has payments**: CancelDue.php:27-31), schedules service ends (services.manage only), cancels the contract. Toast "Renewal declined…" (RenewalController.php:119-130) |
| Empty | no rows | "Nobody to contact today." / "No renewals here." | |

---

## 6. Dashboard: `dashboard/Index.vue` (GET /dashboard)
| Element | Shown when | Notes |
|---|---|---|
| Ledger-check alert | **owner only** AND problems > 0 (DashboardController.php:58; Index.vue:78-100) | first 5 problems |
| KPI cards: Collected this month, Outstanding, Overdue, MRR, Renewals in 30 days (deferred) | billing.view | Collected excludes historical and reversed payments and counts money-in only, office-scoped (DashboardMetrics.php:50-67). Outstanding and Overdue are **money-in only** (:70-84, 223-230) |
| Overdue card → /dues?tab=overdue | always | The card counts only money-in; the triage Overdue tab also lists out dues (compare with its "To collect") |
| Renewals this month: Paid, Declined, Still open, Rate, link to /renewals?tab=this_month | always | rate shows "—" when null |
| Salary bill (per month) | prop exists only with view-salaries (DashboardController.php:62-64; Index.vue:219-233) | **verify it is absent from the response JSON for F without the flag and for AM** |
| Account balances per office (links to /accounts/{id}) | `viewAny Account` (DashboardMetrics.php:188-191) | AM: empty state "No account balances to show / Balances are shown to the owner and finance." |
| Office switcher (sidebar) | dashboard and reports pages (AppSidebar.vue:59-61) | narrows balances and "collected" only |

---

## 7. Forecast: `forecast/Index.vue` (GET /forecast)
Access: money.view (O, F).

| Element | Shown when | Notes |
|---|---|---|
| 30 / 60 / 90 days toggle | always (:122-136) | any other value falls back to 30 (ForecastQuery.php:50) |
| "Also count overdue money in…" checkbox | always (:140-152) | `?include_overdue=1` |
| "Payroll is not included in this view." | no view-salaries (:153-155; ForecastQuery.php:85) | salary dues are dropped by Due::visibleTo |
| "Starts from {office}'s accounts only…" | user has an office (:156-159) | |
| Per-scope cards: Now, In N days, Lowest point; first negative week | always / firstNegativeBucket (:184) | |
| Stale accounts (links to /accounts/{id}) | stale accounts exist (:194-225) | |
| "Next payroll run: X" | nextPayrollCents not null (:228-232), i.e. salary dues visible | |
| Weekly table, expandable rows with dues; "below next payroll" tag | always / when the running balance is below the next payroll | |
| Overdue receivables box (first 8) | count > 0 (:384-421) | "(counted above)" or "(not counted above)" |

---

## 8. Cash report and exports

### 8.1 `reports/Cash.vue` (GET /reports/cash)
| Element | Shown when | Notes |
|---|---|---|
| Export (Excel) | always (:105) | /reports/cash/export?{query} |
| Monthly summary PDF (month dialog) | always (:106-112) | /reports/monthly-summary?month=YYYY-MM&office=. Salary block only with view-salaries (MonthlyFinanceSummary.php:42,57). The month is not range-checked in the UI |
| From / To dates | always (:118-129) | defaults: Jan 1 of this year to today; swapped if reversed (CashReportFilters.php) |
| Office select | user has no office (CashReportController.php:30-32; Cash.vue:131-160) | |
| Account select | always | lists visible accounts; History account excluded |
| "Payroll…not included" note | no view-salaries (:189) | payroll ledger entries filtered out (CashReportQuery.php:55) |
| Money in / Money out / Cash result; category × month table; By office (in, out, result, **balance**, inter-office sent/received) | always | |

### 8.2 Other exports
| Export | Trigger | Gate | Content rules |
|---|---|---|---|
| /dues/export | triage Export | view-billing; attention tab gives 404 | same builder as the tab (DueTriageQuery.php:88-113) |
| /contracts/export | contracts Export | viewAny contract | same filters as the list |
| /clients/{c}/statement | client page | view-billing + view client | from/to default to the current month; over 5 years gives 422 |
| /reports/cash/export, /reports/monthly-summary | cash report | view-reports | as above |
| /employees/{e}/payslip?month= | employee page "Payslip PDF" | view-salaries | 404 "This employee has no salary for that month." |

---

## 9. Payroll

### 9.1 `payroll/Close.vue` (GET/POST /payroll/close)
Access: view-salaries. The default month is the **previous** month (CloseController.php:84-89).

| Element | Shown when | Hidden / disabled | What it does |
|---|---|---|---|
| Adjustments link | always (:160-163) | | /payroll/adjustments?month= |
| "Close {Month}" | always (:164-171) | **disabled** if readyCount = 0, an edited amount is empty or ≤ 0, or pay-now is on and an account or date is missing | opens ConfirmDialog (:446-453): "This creates N salary dues totalling X. … No money moves yet." |
| Month picker (type=month) | always (:216-223) | | GET ?month= |
| Error list (all page errors) | any validation error (:48-50, 225-237) | | e.g. a future month, a missing pay account |
| Result banner "Created N … existing … nothing to pay" | after a close (session `close_result`) (:238-247) | | |
| Table: Employee, Salary, Bonuses, Deductions, Advances, Net (editable for `ready` lines), [Account when pay-now], State badge, note | lines exist (:250-372) | Non-ready lines (exists / nothing) are not editable | |
| Empty: "No one to pay" | no lines (:373-379) | | |
| "Closing covers every employee, so salaries are paid one by one from Triage…" | ready > 0 AND user has an office (:380-386) | | |
| "Also pay these salaries now" card (account for all, method, date) | ready > 0 AND user has no office (`canPayAtClose`, CloseController.php:43; :387-443) | | |

Server (CloseController.php:52-68; CloseMonth.php):
- month: required Y-m; **no later than the current month** ("You cannot close a month that has not started yet."). **The current, unfinished month is accepted.**
- amounts.*: int, 1..99,999,999,999,999 (an override of the net).
- pay.accounts.*: required per ready employee ("Choose the account that pays {name}."). pay.method: recordable methods only. pay.paid_on: Y-m-d, not in the future (checked in RecordPayment).
- pay with an office-restricted actor gives a 422 (CloseMonth.php:58-62).
- Idempotent: unique (employee, period); existing ones are counted as "existing".
- Toast ":count salary dues created." or "Nothing new to close…".

### 9.2 `payroll/Adjustments.vue` (GET/POST /payroll/adjustments)
| Element | Shown when | Notes |
|---|---|---|
| "Back to close" link, "Add" button | always (:64-71) | |
| Month picker | always (:76-82) | default **current** month (AdjustmentController.php:107-112) |
| List: employee, type, amount, reason, paid on, account ("Another office" when the account is in another office for a restricted user) | adjustments exist (:85-112; AdjustmentController.php:47-53) | |
| Empty: "Nothing for this month" | none (:113-120) | |

### 9.3 Adjustment dialog (components/payroll/AdjustmentDialog.vue): POST /payroll/adjustments
| Field | Rule (AdjustmentRequest.php) | UI |
|---|---|---|
| employee_id | required; exists, not deleted. Server authorizes `setSalary` = view-salaries (AdjustmentController.php:79-80) | preselected from the employee page or salary due |
| type | advance, bonus or deduction (AdjustmentType) | |
| month | required Y-m | |
| amount_cents | required, 1..99,999,999,999,999 | |
| reason | required, max 255 | |
| paid_on / method / account_id | **required for an advance**, prohibited otherwise. Advance date not in the future; account must be visible (AddAdjustment) | sent as null for non-advances (:78-85) |
| correction_reason | needed when the month's salary due is already (partly) paid: "This salary is already paid, at least in part. Give a reason to correct it." (SyncSalaryDue.php:62-66) | the field appears after that error (:59-61) |

Success: toast **"Saved."** Side effects: an advance writes a ledger entry; a closed month's salary due is re-synced (it can be canceled when net = 0).

---

## 10. Employees (owner only: team.manage)

### 10.1 `employees/Index.vue`
| Element | Shown when | Notes |
|---|---|---|
| Add employee | always (:47-49) | EmployeeFormDialog |
| Row link → /employees/{id}; "inactive" badge; hire date | always / status ≠ active / hireDate set (:59-75) | |
| Current salary column ("No salary set") | `canSeeSalaries` (:79-83; EmployeeController.php:32-56) | salary attached via a subquery only for view-salaries |
| Empty: "No employees yet" | none (:87-93) | |

### 10.2 `employees/Show.vue`
| Element | Shown when | What it does |
|---|---|---|
| Payslip PDF (month dialog) | canSeeSalaries (:114-120) | /employees/{id}/payslip?month= |
| Advance | canSeeSalaries (:121-127) | AdjustmentDialog with type=advance |
| Edit | always (:128) | EmployeeFormDialog. hourly_rate field only with canSeeSalaries (EmployeeFormDialog.vue:192-200). Initial salary fields only when creating AND canSeeSalaries (:265) |
| Attendance code: value + show/hide | `attendanceCode` revealed (manage-attendance-codes) (:166-185) | |
| "Made before codes could be viewed…" | has a code AND may manage AND none revealed (:192-201) | |
| Make a (new) code / Remove | may manage AND employee active (:203-225) | POST/DELETE /employees/{id}/attendance-code. **No confirmation**; "Make a new code" invalidates the old one. Inactive employee gives 422 (AttendanceCodeController) |
| Salary card + "Add a raise" + history / "No salary yet" | `withSalary` (view-salaries payload) (:262-299) | POST /employees/{id}/salaries: amount 1..99,999,999,999,999; effective_from required. Refused on a duplicate date or inside a closed month (SetSalary). Toast "Salary saved." |

Employee form server rules (EmployeeRequest.php): name required, max 255; phone max 30; hire_date Y-m-d; work_days 1..7 distinct 0-6; schedule start and end both or neither (H:i); expected minutes 0..1440. **salary_cents, salary_from and hourly_rate are `prohibited` without view-salaries** ("You are not allowed to set salaries."). salary_from is required with salary_cents. Setting status inactive keeps or sets left_on (EmployeeController.php:117-122). Toasts "Employee created." / "Employee updated."

---

## 11. Suppliers: `suppliers/Index.vue` (costs.manage: O, F)
| Element | Shown when | What it does |
|---|---|---|
| New supplier | always (:115-117) | POST /suppliers |
| Search | always (:120-127) | `?q=` (name LIKE) |
| Row: name, contact, phone, email, counts of live contracts and open dues | rows exist (:130-173; SupplierController.php:23-42) | |
| Edit | always (:154-160) | PATCH /suppliers/{id} |
| Delete | **always**, even when in use (:161-169) | ConfirmDialog "Delete supplier?" (:219-227). Server refuses if there are live contracts or open dues: **flash error** "This supplier still has open dues or live contracts…" (SupplierController.php:72-77). Otherwise a soft delete, "Supplier deleted." |
| Empty: "No suppliers yet" | none (:174-180) | |

Rules (SupplierRequest.php): name required, max 255; contact max 255; phone max 30; email valid, max 255; notes max 5000. Toasts "Supplier created." / "Supplier updated."

## 12. Categories: `categories/Index.vue` (costs.manage: O, F)
| Element | Shown when | What it does |
|---|---|---|
| New category | always (:97-99) | kind select only on create (:163). name required, max 100, unique per kind; kind required on create, prohibited on edit (CategoryRequest.php). Toast "Category created." |
| Group card per kind; "inactive" badge; "used by the system" | always / !active / system (:103-125) | |
| Rename | **always, including system categories** (:127-133) | PATCH { name }. For a system category the server returns flash error "This category is used by the system. It cannot be renamed or deactivated." (CategoryController.php:52-57) |
| Deactivate / Activate | not a system category (:134-144) | `router.patch({name, active: !active})`: no confirmation, no in-flight guard, errors silent |

---

## 13. QA risks (ordered by severity)

### A. Authorization or visibility mismatches
1. **Postpone is offered on undated milestone dues, and the server always rejects it.** DuePolicy.php:28-31 only checks open. PostponeDue.php:42-46 then throws "This milestone has no date yet…". Repro: on a project contract page, click Postpone on a "Waiting for delivery" due (DueActions.vue:57-65).
2. **The payslip endpoint is open to finance-with-flag, but there is no UI entry point.** PayslipController.php:22 (viewSalary = view-salaries) vs employees/Show.vue:114 (Employees requires team.manage, owner only). Intentional per EmployeePolicy.php:9-13, but test it directly: F (flag on) can GET /employees/{id}/payslip; F (flag off) and AM must get 403.
3. **With the current role map the "no salary" branch of the employee pages cannot be reached.** Only the owner has team.manage, and the owner always has view-salaries (Role.php:33, User.php:187-191). EmployeeController.php:51-56 and Show.vue `canSeeSalaries=false` paths therefore cannot be exercised by a real user. Cover them with feature tests.
4. **Rename is shown for system categories and the server refuses it** (categories/Index.vue:127-133 vs CategoryController.php:52-57). The rejection arrives as a flash error after the dialog. Check the dialog stays open with no inline error.
5. **Supplier Delete is shown while the supplier is in use** (suppliers/Index.vue:161-169 vs SupplierController.php:72-77). Handled by a flash error. Check the confirm dialog closes and the error toast appears.
6. **Contracts list Edit and status actions are not gated on `row.abilities`** (contracts/Index.vue:166-177). They are equivalent today (update = changeStatus = view, ContractPolicy.php:26-40), but they will drift if the policy tightens. Show.vue gates both (:85, :136).
7. **Edit is allowed on canceled contracts** (ContractPolicy.php:26-29; no status check in UpdateContract). Dues are not regenerated (GenerateDues.php status guard), but amount, notes and lines change on a dead contract.
8. **Salary inference through balances.** For F without view-salaries, cash report lines drop payroll (CashReportQuery.php:55), but the "By office → balance" column (account withBalance) and the dashboard balances include payroll outflows. Compare in − out against the change in balance over the period to estimate the payroll total. Also confirm the `salary` key is absent from the dashboard JSON (DashboardController.php:62-64) and `payrollEmployees`/`payrollTypes` are empty on /dues (TriageController.php:95-101) for F (flag off) and AM.
9. **Technical role: confirm there are no amounts anywhere.** All billing routes return 403 or redirect (see 0.5). /dues redirects silently to Today (TriageController.php:42-44): no toast explains why. Test with direct URL hits, including exports and the JSON endpoints POST /dues/{id}/reminders and /renewals/{c}/remind (expect 403).

### B. Money or destructive actions with weak confirmation, and double-submit
10. **Resume contract has no confirmation and shows no error** (ContractStatusActions.vue:39-50). One click regenerates dues (ChangeContractStatus.php revive). A 422 (e.g. the contract was canceled in another tab) is silent because errors are only shown inside the dialog.
11. **Milestone "Mark delivered" / "Mark as requested" have no confirmation, no processing guard and silent errors** (MilestonesCard.vue:58-72, 193-208). A double click sends two posts; the second 422 ("already marked") is silently dropped. Delivering also dates the due (a money effect).
12. **Rebalance can save numbers that were never previewed.** Save is only blocked until the *first* preview (MilestonesCard.vue:221). Editing values afterwards does not clear `plan` (only `watch(mode)` does, :90-93). Repro: preview, change an amount, Save; the un-previewed split is applied.
13. **Renewal "Mark notified" / "Client confirmed" have no guard and can downgrade the state.** RenewalActions.vue:43-49 has no confirmation or in-flight lock. RecordRenewalAnswer overwrites any state, so a Confirmed renewal can be set back to Notified by a mis-click.
14. **Supplier delete ConfirmDialog is hard-coded `:processing="false"`** (suppliers/Index.vue:225). A double click on Delete fires two DELETEs (the second returns 404).
15. **Attendance code "Make a new code" / "Remove" have no confirmation** (employees/Show.vue:52-63, 210-224). The employee's current code stops working immediately.
16. **Category Deactivate has no confirmation, and it breaks editing of cost contracts that use the category.** ContractController.php:269-283 lists active categories only, and ContractRequest.php:89-94 requires `active=true`. Editing a cost contract whose category was deactivated fails with "selected category id is invalid" until another category is chosen.
17. **A WhatsApp reminder is logged as sent before anything is sent.** A DueReminder row and timeline ReminderSent are written when the link is built (BuildDueReminder.php:64-79; SendRenewalReminder also sets state Notified). Closing WhatsApp without sending still counts as contact. This affects the renewal ladder and "last contact".

### C. Logic or labelling bugs
18. **"Postpone" can move a due earlier.** Any date ≥ today and ≠ the current date is accepted (PostponeDue.php:36-52). A future due can be pulled forward and is logged as "postponed". The dialog defaults to today (PostponeDueDialog.vue:28), so on a due dated today the default gives "Choose a different date."
19. **Payroll accepts closing the current, unfinished month** (CloseController.php:55-57 only rejects later months). Its salary dues freeze the month, and a raise dated inside it is then refused (SetSalary closed-month check).
20. **Outgoing amounts are shown in "income" green.** contracts/Index.vue:139, contracts/Show.vue:106, triage/Index.vue:147 (attention list) hard-code `direction="in"`, so supplier cost contracts look like income.
21. **Renewals ignore the currency label setting.** `<MoneyText>` without `:symbol` falls back to "DA" (renewals/Index.vue:120, 217; MoneyText.vue:15). Change CURRENCY_LABEL in settings and compare with the triage and dashboard pages.
22. **"New contract" is disabled when there are no clients, even for finance creating a supplier cost contract** (contracts/Index.vue:93-98). The search placeholder says "client name" but also matches suppliers (ContractIndexQuery.php:27-33).
23. **Browser date vs Algiers date.** Pay, postpone, settle and payroll dialogs use the browser's `new Date()` for defaults and min/max (PayDueDialog.vue:45, 51; PostponeDueDialog.vue:28, 54). The server uses AlgerianDate. Testers in another timezone around midnight will see off-by-one acceptance or rejection.
24. **The dashboard "Overdue" card and the triage Overdue tab measure different things.** The card is money-in only (DashboardMetrics.php:76-84, 223-230). The tab it links to also lists money-out dues. Compare the card with the tab's "To collect", not with the row count.
25. **Contract cancel/pause copy is incomplete.** It says "Open future dues are canceled". Overdue, today's and part-paid dues stay open (CancelOpenFutureDues.php), and a cancel can still leave money owed on the client.
26. **Amount limits differ slightly between forms** (cosmetic): DueRequest, adjust and contract max 99,999,999,999,999 vs PaymentRequest and settle max 100,000,000,000,000.
27. **Declining a renewal whose due is part-paid fails with a reason-field error** "This due has payments on it…" (DeclineRenewal → CancelDue.php:27-31). The UI offers "Client declined…" anyway (RenewalActions.vue:75-81).
28. **The contracts list Edit dialog has no lines, so it can only change the total.** It errors for multi-line or multi-unit contracts (UpdateContract.php:136-140). Testers should use the Edit on the contract page instead.
