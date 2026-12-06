# QA catalog D: Money, Team (attendance), Admin, User settings, Auth, Sidebar

Derived from the code at commit 9847aa5 (main). Paths are relative to the repo root. "O/F/AM/T" = owner / finance / account_manager / technical.
How it works: every `Capability` is shared to the page as `page.props.auth.user.abilities['<cap>']` (HandleInertiaRequests.php:63-72), plus `view-salaries`, `view-attendance`, `manage-attendance`, `record-history`. Vue reads them via `useAbilities().can()` (composables/useAbilities.ts) or `auth.user.abilities` (AppSidebar.vue:232).
Toasts: `flash.success|error|warning|info` → kit/Toast.vue:15-35; `Inertia::flash('toast', …)` → lib/flashToast.ts (used by settings/*).
Form errors: `FormDialog` lists every error under the fields unless the field is in `inlineFields` (kit/FormDialog.vue:58-64).

---

## 0. Role → capability table (app/Enums/Role.php:31-63, User.php:138-145, AppServiceProvider.php:45-53)

| Capability / extra | O | F | AM | T |
|---|---|---|---|---|
| clients.view | Y | Y | Y | Y |
| clients.manage | Y | Y | Y | – |
| clients.import, clients.legal | Y | Y | – | – |
| notes.manage | Y | Y | Y | Y |
| services.view | Y | Y | Y | Y |
| services.create | Y | – | Y | Y |
| services.manage | Y | – | – | Y |
| catalog.manage | Y | – | – | – |
| billing.view | Y | Y | Y | – |
| billing.manage, costs.manage, money.view | Y | Y | – | – |
| money.admin | Y | – | – | – |
| attendance.view (= gate `view-attendance`) | Y | Y | – | – |
| team.manage (= gates `manage-attendance`, `manage-attendance-codes`) | Y | – | – | – |
| insights.margin | Y | – | – | – |
| vault.use | Y | flag | flag | flag (`users.vault_access`, User.php:140) |
| vault.audit, users.manage, offices.manage, settings.manage, audit.view | Y | – | – | – |
| `view-salaries` (User.php:187-191) | Y | only if `KHAZNA_FINANCE_CAN_VIEW_SALARIES=true` (config/khazna.php) | – | – |

Office restriction: any user with `office_id` set sees only that office's accounts/transfers/entries/reconciliations (`visibleTo`, Office.php:38-43, HasVisibility.php:20-30, AccountPolicy.php:20-24).

---

## 1. Sidebar (components/AppSidebar.vue + NavMain.vue)

Filter: item shown iff `abilities[item.ability] === true` (AppSidebar.vue:259-268). `roles` is never set on any item. Badge shown iff value is truthy (NavMain.vue:57) → 0 and null hide it.

### 1.1 Menu item × role

| # | Item (group) | href | ability (AppSidebar.vue line) | O | F | AM | T | Server gate for the target | What a hidden-role user gets by URL |
|---|---|---|---|---|---|---|---|---|---|
| 1 | Today (Overview) | / | none (:75-79) | Y | Y | Y | Y | auth+verified only | – |
| 2 | Dues (Overview) | /dues | billing.view (:80-85) | Y | Y | Y | – | TriageController.php:42-44 | T: **302 redirect to /** (not 403) |
| 3 | Renewals (Overview) badge `counts.renewals` | /renewals | billing.view (:86-92) | Y | Y | Y | – | `can:view-billing` web.php:99 | 403 |
| 4 | Dashboard (Overview) + OfficeSwitcher | /dashboard | billing.view (:93-98) | Y | Y | Y | – | `can:view-billing` web.php:97 | 403 |
| 5 | Forecast (Overview) | /forecast | money.view (:99-104) | Y | Y | – | – | `can:view-forecast` web.php:275 | 403 |
| 6 | Cash report (Overview) + OfficeSwitcher | /reports/cash | money.view (:105-110) | Y | Y | – | – | `can:view-reports` web.php:276 | 403 |
| 7 | Clients (Receivables) | /clients | none (:111-115) | Y | Y | Y | Y | ClientPolicy viewAny clients.view | – |
| 8 | Follow-ups (**Platform**, ungrouped) | /follow-ups | notes.manage (:116-121) | Y | Y | Y | Y | ClientInteractionController followUps annotate | – |
| 9 | Services (Services) | /services | services.view | Y | Y | Y | Y | ServicePolicy viewAny | – |
| 10 | Deadlines (Services) badge `counts.deadlines` | /deadlines | services.view | Y | Y | Y | Y | DeadlineController.php:30 | – |
| 11 | Monitors (Services) badge `counts.monitors` | /monitors | services.view | Y | Y | Y | Y | MonitorIndexController:19 | – |
| 12 | Contracts (Receivables) | /contracts | billing.view (:142-147) | Y | Y | Y | – | ContractPolicy viewAny billing.view | 403 |
| 13 | Accounts (Money) | /accounts | money.view (:148-153) | Y | Y | – | – | AccountPolicy viewAny | 403 |
| 14 | Employees (Team) | /employees | team.manage (:154-159) | Y | – | – | – | EmployeePolicy viewAny | 403 |
| 15 | Attendance (Team) | /attendance/sessions | view-attendance (:160-165) | Y | Y | – | – | AttendanceSessionPolicy viewAny | 403 |
| 16 | Payroll (Team) | /payroll/close | view-salaries (:166-171) | Y | flag | – | – | `can:view-salaries` web.php:266 | 403 |
| 17 | Service catalog (**Platform**) | /catalog | catalog.manage | Y | – | – | – | ServiceTypePolicy viewAny | 403 |
| 18 | Suppliers (Money) | /suppliers | costs.manage | Y | Y | – | – | SupplierPolicy viewAny | 403 |
| 19 | Categories (Money) | /categories | costs.manage | Y | Y | – | – | CategoryPolicy viewAny | 403 |
| 20 | Users (Admin) | /users | users.manage | Y | – | – | – | UserPolicy viewAny | 403 |
| 21 | Offices (Admin) | /offices | offices.manage | Y | – | – | – | OfficePolicy viewAny | 403 |
| 22 | Settings (Admin) | /settings | settings.manage | Y | – | – | – | SettingPolicy viewAny | 403 |
| 23 | Audit log (Admin) | /audit-log | audit.view | Y | – | – | – | gate view-audit-log | 403 |
| 24 | Vault access log (**Platform**) | /vault/access-log | vault.audit | Y | – | – | – | CredentialPolicy audit | 403 |
| 25 | UI kit (Admin) | /dev/ui | settings.manage **and** `import.meta.env.DEV` (:220-229) | Y (Vite dev only) | – | – | – | EnsureDevToolsEnabled (local/staging else 404) + `can:view-dev-tools` web.php:306 | 404 outside local/staging; 403 non-owner |

Expected section order (Map insertion order, NavMain.vue:22-31): Overview, Receivables, **Platform**, Services, Money, Team, Admin.
- O: all 7 sections. F: Overview(Today,Dues,Renewals,Dashboard,Forecast,Cash report), Receivables(Clients,Contracts), Platform(Follow-ups), Services(3), Money(Accounts,Suppliers,Categories), Team(Attendance[,Payroll if flag]). AM: Overview(Today,Dues,Renewals,Dashboard), Receivables(Clients,Contracts), Platform(Follow-ups), Services(3). T: Overview(Today), Receivables(Clients), Platform(Follow-ups), Services(3).
- Vault flag on a non-owner does NOT add any sidebar item (vault.audit stays owner-only).

### 1.2 Badges (SidebarCounts.php:20-31)
| Badge | Computed when | Value | Hidden when |
|---|---|---|---|
| Renewals | billing.view | renewals to contact today | 0 / null |
| Deadlines | services.view | overdue or ≤7 days | 0 / null |
| Monitors | services.view | monitors not up | 0 / null |
Cache: 5 min per user (SidebarCounts.php:22); flushed only when **that** user makes a non-GET request (HandleInertiaRequests.php:49-51).

### 1.3 Other sidebar behaviour
| Element | Shown when | Notes |
|---|---|---|
| OfficeSwitcher | URL matches `^/(dashboard|reports)(/|?|$)` (AppSidebar.vue:61-63) | see §6 |
| Active highlight | exact pathname match (useCurrentUrl.ts isCurrentUrl, startsWith=false) | Accounts not highlighted on /accounts/5, /accounts/transfers; Attendance not highlighted on /attendance/presence etc. |
| User menu (footer) | always | Settings → /settings/profile; Log out (UserMenuContent.vue:34-53) |

---

## 2. Accounts

### 2.1 /accounts (accounts/Index.vue) — `GET accounts` web.php:218
Server: AccountPolicy::viewAny = money.view (O, F). AM/T → 403. Lists `withoutHistory()->visibleTo(actor)` (AccountController.php:30-37).

| Element | Shown when | Hidden/disabled when | Does |
|---|---|---|---|
| Reconcile / Transfers / Manual entries buttons | always (page already gated) | – | links (Index.vue:67-75) |
| New account | `canCreate` = money.admin → O only (Index.vue:76, AccountController.php:91) | F | opens AccountFormDialog → POST /accounts |
| StatCard "Total across active accounts" | always | – | sum of **active** accounts only (AccountController.php:68) |
| Empty state "No accounts yet" | `groups.length === 0` (Index.vue:87) | ≥1 account | – |
| Office card + group total | per office with ≥1 visible account | – | group total = active accounts only (AccountController.php:48) |
| Account name link | always | – | /accounts/{id} |
| "inactive" badge | `!account.active` (Index.vue:124-127) | active | – |
| Edit | `account.canEdit` = money.admin AND not historical (AccountPolicy.php:32-35) → O only | F; History account | opens dialog → PATCH /accounts/{id} |
| "History (before Khazna)" block | `historyAccounts.length > 0` (Index.vue:146-167) | none | links to /accounts/{id} of each history account |

### 2.2 Account form dialog (components/accounts/AccountFormDialog.vue) — AccountRequest.php:21-48, SaveAccount.php
| Field | Create | Edit | Rules / messages |
|---|---|---|---|
| Office (select, all **active** offices, not office-restricted: AccountController.php:92-97) | required | disabled (AccountFormDialog.vue:103), stripped from payload (:64) | `prohibited` on edit → "An account cannot be moved to another office." |
| Type (cash/ccp/bank/other) | required | editable | enum except historical |
| Name | required ≤100 | required | unique per office → "This office already has an account with that name."; "History (before Khazna)" (case-insens.) → "This name is kept for the History account." |
| Opening balance | required int ±1e14 | disabled if `openingLocked` | "Enter the opening balance, even if it is zero."; changed after entries → "This account already has entries, so its opening balance and date can no longer change." (SaveAccount.php:35-42) |
| Opening date | required Y-m-d | disabled if `openingLocked` | "Choose the date the opening balance was counted." |
| Active checkbox | not shown | shown (:168-171) | deactivating with balance ≠ 0 → "This account still has a balance. Move it elsewhere before deactivating the account." (SaveAccount.php:45-49) |
Success: toast "Account created." / "Account updated." (back 303). Dialog description switches to "This account has entries, so its opening balance and date are locked." when locked.

### 2.3 /accounts/{id} (accounts/Show.vue) — web.php:222
Server: AccountPolicy::view = money.view AND (no office restriction OR same office). Otherwise 403. History accounts are viewable here.
Query: `from`,`to` Y-m-d, `to after_or_equal from` → invalid → validation redirect.

| Element | Shown when | Does |
|---|---|---|
| Export to Excel | always | GET /accounts/{id}/statement/export + current query (ExportButton.vue:24-28) |
| Statement PDF | always | GET /accounts/{id}/statement (+query); >2000 lines → 422 JSON → toast "This period has more than 2000 lines. Choose a shorter period, or export to Excel." (AccountStatementController.php:32-36) |
| All accounts | always | /accounts |
| Edit | `account.canEdit` (O, non-history) | dialog (offices=[]) |
| StatCards Current balance / Opening (range start) / In / Out | always | – |
| From / To date filters | always; To `min=from`, From `max=to` | auto-apply on change |
| Clear | `from || to` (Show.vue:144-151) | clears both |
| Empty "No entries" | `entries.data.length === 0` | – |
| Pagination Previous/Next | `last_page > 1`, each when its url exists (50/page) | – |
| Footer text | always | contains stale copy "Excel export arrives in a later phase." (Show.vue:255) — **bug**, export exists |
Exports: same `view` policy; payroll lines masked for users without view-salaries (AccountStatementController.php:18-22).

### 2.4 /accounts/transfers (accounts/Transfers.vue) — web.php:207-209
Server: TransferPolicy viewAny/create = money.view (O, F). List: transfers whose **both** accounts are visible, last 200, no pagination (TransferController.php:27-34).

| Element | Shown when | Does |
|---|---|---|
| Manual entries link | always | – |
| New transfer | always (create = money.view) | FormDialog → POST /accounts/transfers |
| Row: from → to | always | – |
| "Inter-office: A → B" pill | `interOffice` | – |
| "(reversed)" + row at 60% opacity | `reversed` | – |
| fee / note / by / reversed: reason meta | each when non-empty | – |
| Reverse (red) | `canReverse` = view AND not reversed (TransferPolicy.php:29-32) | ReverseDialog → POST /accounts/transfers/{id}/reverse |
| Empty "No transfers yet" | 0 rows | – |

Transfer form (TransferRequest.php:17-27, RecordTransfer.php):
| Field | Req | Rules / message |
|---|---|---|
| From | req | "Choose the account the money leaves."; must be visible+active non-history → "Choose one of the accounts available to you." |
| To | req | different → "Choose two different accounts." |
| Amount | req | int 1..99,999,999,999,999 → "Enter the amount." / "Enter an amount greater than zero." |
| Fee | opt | int ≥0; booked as extra out entry on source, category Bank fees |
| Date | req | Y-m-d; future → "The transfer date cannot be in the future."; before an account's opening date → "This account starts on {d M Y}. Choose that date or a later one." (LedgerWriter) ; UI `max` = browser-local today (Transfers.vue:232) |
| Note | opt | ≤255 |
No balance check: a transfer can overdraw the source. Success toast "Transfer recorded."
Reverse dialog (components/ledger/ReverseDialog.vue): Reason required ≤1000 → "Enter a reason for the reversal."; already reversed → "This transfer has already been reversed."; toast "Transfer reversed."; opposite entries dated **today**.

### 2.5 /accounts/entries (accounts/Entries.vue) — manual entries + receipts — web.php:213-216
Server: ManualEntryPolicy viewAny/create = money.view (O, F). List last 200 (ManualEntryController.php:37), entries of visible accounts; entries in category "Salaries" hidden from users without view-salaries (ManualEntryController.php:34); Salaries category also hidden from the category select (:59).

| Element | Shown when | Does |
|---|---|---|
| Transfers link, New entry | always | FormDialog → POST /accounts/entries (multipart) |
| Row description, "(reversed)" | reversed → 60% opacity | – |
| Meta: date · account · category · by · reversed: reason | – | office name is sent but not displayed |
| Amount +green / −red | direction in/out | – |
| Receipt (paperclip) | `hasReceipt` (Entries.vue:170-183) | opens GET /accounts/entries/{id}/receipt in new tab; 403 for payroll entry w/o view-salaries (:99); 404 if file missing |
| Reverse | `canReverse` = view AND not reversed | ReverseDialog → POST …/reverse, toast "Entry reversed." |
| Empty "No manual entries yet" | 0 rows | – |

Entry form (ManualEntryRequest.php:20-31, RecordManualEntry.php):
| Field | Req | Rules / message |
|---|---|---|
| Account | req | "Choose the account."; visible+active → "Choose one of the accounts available to you." |
| Direction (Money out default / Money in) | req | changing it clears Category (Entries.vue:87-90) |
| Amount | req | min 1 → "Enter an amount greater than zero." |
| Date | req | not future → "The date cannot be in the future."; ≥ opening date |
| Category | req | filtered client-side by kind; server: active + matching kind → "Choose a cost category." / "Choose a income category." (grammar bug "a income", RecordManualEntry.php:54-55) |
| Description | req ≤255 | blank after trim → "Enter a description." |
| Receipt | opt | ≤5 MB, jpg/png/webp/pdf → "The receipt must be an image (JPG, PNG, WebP) or a PDF." / "The receipt must be 5 MB or smaller." |
Toast "Entry recorded."

### 2.6 /accounts/reconcile (accounts/Reconcile.vue) — web.php:210-212
Server: ReconciliationPolicy viewAny/create = money.view; adjust = money.view AND office match. Query `account` (falls back to first visible active account), `as_of` (future → today).

| Element | Shown when | Does |
|---|---|---|
| "N accounts are due for a count…" banner | `dueCount > 0`; due = never counted OR last count > 7 days (cash) / > 30 days (others) (ReconciliationController.php:24-26,55-62) | – |
| Account list buttons + "due" pill | every visible active account; pill when due | reloads with ?account= |
| New count form | `selectedId` (Reconcile.vue:190) | – |
| Empty "No account to reconcile" | no active visible account | – |
| Date "Balance at the end of" | min opening date, max browser today | reloads system balance |
| "Khazna expects" | always; "—" if date < opening | – |
| Difference box | counted entered; green "The balance matches." / amber "Difference: ±X (more/less…)" | – |
| "What to do with the difference" radios | difference ≠ 0 | record (shows Reason) / leave open |
| Errors list | any | inline `<p role=alert>` |
| Save the count | disabled while processing or counted empty | POST /accounts/reconcile → toasts "Reconciled: the balance matches." / "Reconciled and the difference was recorded." / "Saved. The difference is left open to investigate." |
| History card | `selectedId`; last 50 | – |
| "Record the difference" | row `open` (diff≠0, no adjustment) AND `canAdjust` | ReverseDialog (submit "Record") → POST /accounts/reconcile/{id}/adjust; ledger moved since → "The ledger changed after this count, so the difference is no longer X. Count the account again."; toast "The difference was recorded." |
Form rules (ReconciliationRequest.php:17-27): account_id req; as_of req Y-m-d not future, ≥ opening; counted req int ±1e14 (negative allowed); note ≤500; record_difference bool; reason ≤255 required_if_accepted → "Enter a reason for the adjustment."

---

## 3. Attendance (pages/attendance/*, components/attendance/*)

Gates: view = `view-attendance` (O, F); every change = team.manage (O). Policies extend BasePolicy (owner always true). Tabs (AttendanceNav.vue:9-26): Sessions, Who is working, **Corrections (manage-attendance only)**, Monthly summary, Holidays, Leave, Settings. AM/T → 403 on every attendance URL; F → 403 on /attendance/corrections and on every POST/PATCH/DELETE.

### 3.1 /attendance/sessions (Sessions.vue) + export
| Element | Shown when | Does |
|---|---|---|
| Export to Excel | always (O, F) | GET /attendance/sessions/export + current filters (SessionsExportController, policy viewAny) |
| Add session | manage-attendance (O) (Sessions.vue:178) | SessionDialog → POST /attendance/sessions |
| Description | O: "…Manual changes need a reason and are audited." / F: "Every recorded session." | – |
| Search (debounced 350 ms), Employee, Status (Open/Closed/Auto-closed), From, To | always | query string q, employee, status, from, to |
| Clear | any filter set | – |
| Columns Employee*, Started*, Ended ("Still open"), Worked, Status*, Review, Source (*sortable; server whitelist startedAt/employeeName/status) | always | – |
| Actions column | manage-attendance (O) (Sessions.vue:62-64) | – |
| ↳ Approve | `reviewStatus === 'needs_review'` | ConfirmDialog, reason required ("What did you check?") → POST …/approve, toast "Session approved." |
| ↳ Edit | always (O) | SessionDialog → PATCH |
| ↳ Delete (trash) | always (O) | ConfirmDialog destructive, reason required → DELETE, toast "Session deleted." |
| Empty "No sessions found" | 0 rows; text differs O/F | – |
| Rows per page 10/25/50, paging | DataTable | per_page whitelist 10/25/50 |

SessionDialog fields (AttendanceSessionRequest.php:24-30): Employee (req, not soft-deleted; **inactive employees accepted**; disabled on edit; moving → "A session cannot be moved to another employee."), Started at (req, `Y-m-d\TH:i`, not future), Ended at (opt, after start → "The end time must be after the start time.", not future), Report ≤5000, Blockers ≤5000, Reason (req ≤1000 → "A reason is required for a manual attendance change."). Submit disabled until employee+start+reason. Overlapping open session → "This employee already has an open session." Toasts "Session added." / "Session updated."

### 3.2 /attendance/presence (Presence.vue)
Polls every 30 s (`usePoll(30000, only presence)`). Lists active employees, sorted working → away → offline.
| Element | Shown when | Does |
|---|---|---|
| Working / Away / Offline counters | always | – |
| Empty "No active employees" | 0 active employees | – |
| "since HH:MM" | sinceLabel | – |
| "Still checked in after their planned end (HH:MM). Forgot to check out?" | `overdue` | – |
| Check out... | manage-attendance AND `sessionId` (Presence.vue:134-141); primary style when overdue | FormDialog → POST /attendance/sessions/{id}/check-out |
| State badge Working/Away/Offline | always | – |
Check-out form (AttendanceCheckOutRequest): ended_at req `Y-m-d\TH:i` not future ("Give the time the employee stopped working."), reason req ≤1000. Already closed → "This employee has already checked out."; bad time → "The end time must be after the check-in time and not in the future." Toast "{name} checked out at HH:MM."

### 3.3 /attendance/summary (Summary.vue) + exports
| Element | Shown when | Does |
|---|---|---|
| Export to Excel (team) | always | GET /attendance/summary/export?month= |
| Prev month | always | ?month=YYYY-MM |
| Next month | disabled when `nextMonth === null` (current month); future `month` in URL clamps to current (Dates.php:34-45) | – |
| Empty "No employees" | roster empty | – |
| "N sessions were closed automatically and not yet checked" | `notChecked > 0` | – |
| "To make up" amber | `toMakeUpMinutes > 0` | – |
| View | always | /attendance/sessions?employee=&from=&to= |
| Excel / PDF per employee | always | /attendance/summary/{employee}/export|pdf?month= (policy viewAny → O, F; code comments say "Owner only": AttendanceReportController.php:23, SessionsExportController.php:15) |

### 3.4 /attendance/corrections (Corrections.vue) — O only (CorrectionRequestPolicy viewAny = team.manage); F → 403 and tab hidden.
| Element | Shown when | Does |
|---|---|---|
| Empty "No correction requests" | no pending | – |
| Proposed start … instead of … | `proposedStartedAt` | – |
| Proposed end … instead of … / "open" | always | – |
| Note | note | – |
| Reject / Approve | always | ConfirmDialog, reason ("Why?") required → PATCH …/approve|reject; errors (overlap, invalid end, already decided) shown as **toast** (Corrections.vue:56-62); toasts "Correction approved." / "Correction rejected." |

### 3.5 /attendance/holidays (Holidays.vue)
| Element | Shown when | Does |
|---|---|---|
| Add a holiday | manage-attendance | FormDialog: Date (req Y-m-d, "Choose the date of the holiday."), Name (req ≤255, "Give the holiday a name."); submit disabled if empty; same date again **silently overwrites the label / restores a removed one** (AddHoliday.php); toast "Holiday saved." |
| Year prev/next | always | ?year= clamped 2000-2100 (HolidayController) |
| Empty "No holidays this year" (+hint only for O) | 0 | – |
| Remove (trash) | manage-attendance | ConfirmDialog destructive, reason required → DELETE, toast "Holiday removed." |

### 3.6 /attendance/leave (Leave.vue)
| Element | Shown when | Does |
|---|---|---|
| Add leave | manage-attendance | FormDialog → POST /attendance/leave |
| Year nav | always | clamped 2000-2100 |
| Row: employee · type · period · N work days · reason | approved leaves overlapping the year | – |
| Cancel leave (trash) | manage-attendance | ConfirmDialog destructive, reason required → DELETE (hard delete with audit reason), toast "Leave cancelled." |
Form (LeaveEntryRequest): employee req, **active** ("Choose an employee."; deactivated → "This employee is deactivated."); type paid/unpaid/sick; from/to req, to ≥ from ("The last day cannot be before the first day."), span < 366 days ("One leave can last at most a year…"); overlap → "This employee already has leave on some of these days."; reason ≤1000. Toast "Leave saved."

### 3.7 /attendance/settings (Settings.vue)
O: editable + "Save settings". F: all inputs disabled, Save hidden, description "Only the owner can change these settings." (Settings.vue:47-51,130).
Rules (AttendanceSettingsRequest): auto_close_time req H:i; paid_break_minutes req 0..1440; self_correction_enabled req bool; self_correction_hours req 1..168. Errors listed above Save. Toast "Attendance settings saved."

### 3.8 Employee attendance code (employees/Show.vue "Attendance" card) — routes web.php:230-231, gate manage-attendance-codes (O)
| Element | Shown when | Does |
|---|---|---|
| Code ••••••, eye toggle | `attendanceCode` (only sent to O, EmployeeController.php:71) | show/hide |
| "Set on …" / "No code yet" | always | – |
| "Made before codes could be viewed…" | has code AND can manage AND code not readable | – |
| Make a code / Make a new code | can manage AND employee active | POST …/attendance-code, **no confirmation**; new code ends every /work sign-in made with the old one; inactive → 422 (AttendanceCodeController.php:21); toast "New attendance code made for {name}." |
| Remove | can manage AND active AND has code | DELETE, **no confirmation**, toast "Attendance code removed." |

### 3.9 /work (work/Enter.vue) — employee check-in entry, **no login** (web.php:75-87)
Shown when no valid work session (WorkController show). Field: 4-digit code (password input, maxlength 12; old 6-digit codes still accepted); Continue enabled only at exactly 4 or 6 digits. POST /work/enter: wrong → "That code is not right. Check it with the owner."; limits per IP 5/min, 20/h → "Too many wrong codes. Wait a few minutes and try again."; **site-wide 30/h, 100/day** → "Code entry is paused after too many wrong codes. Ask the owner to resume it." (CodeEntryLimits.php). Reaching a site-wide limit notifies owners ("Check-in paused", bell) and shows a banner with **Resume check-in** on /attendance/presence (POST /attendance/code-entry/resume, manage-attendance). Only active employees' codes match. Session lasts 14 h. After entry → work/Dashboard (out of scope here).

---

## 4. Admin

All four controllers authorize via policies extending BasePolicy (`before`: owner → true) plus users/offices/settings/audit capabilities (owner-only) → F/AM/T get 403.

### 4.1 /users (admin/Users.vue) — web.php:293-298
| Element | Shown when | Does |
|---|---|---|
| New user | always | FormDialog → POST /users |
| Columns User*, Email, Role, Office ("All offices" if null), Status, Vault, actions | always | *sort header is inert, see risks |
| Status badge | active/inactive | – |
| Vault cell | `canUseVault`: badge "Access" (flag) / "Owner" when 2FA on, amber "No 2FA" when off; else "—" | – |
| Edit | every row incl. self | FormDialog → PATCH /users/{id} |
| Key icon (send reset link) | every row | `window.confirm("Send a password reset link to …?")` → POST …/password-reset; toast "Password reset link sent." or error = broker status (throttled 60 s per email) |
| Lock icon (set password) | every row incl. self and other owners | FormDialog → PUT …/password, toast "Password updated." |
| Trash | `!isSelf` (Users.vue:220-229) | `window.confirm("Delete NAME (EMAIL)? This cannot be undone.")` → DELETE; toasts "User deleted." / "At least one active owner is required." / "This user is linked to other records and cannot be deleted. Deactivate the account instead." ; self → 403 "You cannot delete your own account." (UserController.php:140) |

User form (UserStoreRequest / UserUpdateRequest):
| Field | Create | Edit | Rules / messages |
|---|---|---|---|
| Name | req ≤255 | req | – |
| Email | req email ≤255 unique | req unique ignore self | email change by admin does **not** reset verification |
| Role | req enum (default account_manager) | req | demoting last active owner → "At least one active owner is required." (UserController.php:87-98) |
| Office | nullable, any office incl. **inactive** (UserController.php:35-39) | same | – |
| Temporary password + Confirm | req, `Password::defaults()` (prod: ≥12, mixed case, letters, numbers, symbols, uncompromised; non-prod: Laravel default) + confirmed | not shown | user is auto-verified (UserController.php:67), never forced to change it |
| Active | default true | req | self false → "You cannot deactivate your own account." |
| Vault access | shown when role ≠ owner (Users.vue:321) | same | losing it emails vault auditors the offboarding list (User.php:90-102) |
Toasts "User created." / "User updated."
Set password dialog: password req, defaults, confirmed; "Generate a strong password" fills both fields with 16 random chars and reveals them.

### 4.2 /offices (admin/Offices.vue) — web.php:289-291 (no delete route)
| Element | Shown when | Does |
|---|---|---|
| New office | always | FormDialog → POST /offices, toast "Office created." |
| Columns Office*, City, Users (count), Status | always | – |
| Edit | every row | PATCH /offices/{id} (name, city, active checkbox), toast "Office updated." |
| Deactivate | `row.active` | ConfirmDialog "Deactivate office?" → PATCH with active=false; last active office → validation "At least one active office is required." (OfficeController update) |
Fields: name req ≤100, city req ≤100 (no uniqueness), active bool. Name/City errors shown inline **and** again in the dialog list.

### 4.3 /settings (admin/Settings.vue) — web.php:300-301
O only. Single form → PATCH /settings → toast "Settings saved."; audit reason "Settings updated by the owner".
| Field | Rule (SettingsUpdateRequest) | Error rendered in UI? |
|---|---|---|
| Week starts on | req in saturday/sunday/monday | no |
| Currency label | req ≤10 | no |
| Salary due day | req int 1..28 | no |
| Milestone payment term (days) | sometimes int 0..365 | no |
| WhatsApp reminder | req ≤1000 | yes (Settings.vue:149-154) |
| Notice ladder per cycle | comma list of ±1..3-digit ints, each ≤366 | yes |
| Renewal templates before/today/after × fr/ar | req ≤1000 | yes |
| Google Play target API day + month | month 1..12, day valid for month ("That day does not exist in that month."); changing moves open Android deadlines | day only |
| Suspension after (days) | 1..365 | no |
| Quiet days for a new monitor | 0..60 | no |

### 4.4 /audit-log (admin/AuditLog.vue) — web.php:303
O only (gate view-audit-log). Filters User (all users), Entity (distinct subject types), From, To — applied only on **Apply**; no Clear; from > to not checked. Columns When, User ("System" if none), Event, Entity (basename), Reason ("—"), Changes (old → new summary, truncated). Server per_page whitelist 10/25/50, default 25.

---

## 5. User settings (/settings/*, routes/settings.php)

| Route | Middleware | Who |
|---|---|---|
| GET/PATCH settings/profile | auth (no `verified`) (settings.php:10-13) | every logged-in user, even unverified |
| DELETE settings/profile | auth, verified | every role |
| GET settings/security | auth, verified, **password.confirm** (RequirePassword) | every role |
| PUT settings/password | throttle:6,1 | every role |
| POST/DELETE settings/login-code | password.confirm | every role |
| settings/appearance, settings/notifications | auth, verified | every role |
Settings sub-nav (layouts/settings/Layout.vue): Profile, Security, Appearance, Notifications — same for every role.

### 5.1 Profile (settings/Profile.vue)
| Element | Shown when | Does |
|---|---|---|
| Name (req ≤255), Email (req email ≤255 unique) | always | PATCH → toast "Profile updated."; email change sets `email_verified_at = null` (ProfileController.php:45-47) |
| "Your email address is unverified. Click here to re-send…" | mustVerifyEmail AND not verified | POST email/verification-notification (throttle 6,1) |
| "A new verification link has been sent…" | status = verification-link-sent | – |
| Delete account (components/DeleteUser.vue) | **always, every role** | Dialog + current password → DELETE settings/profile; last active owner → "You are the only active owner. Make someone else an owner before deleting this account."; success → session dropped, redirect / |

### 5.2 Security (settings/Security.vue)
| Element | Shown when | Does |
|---|---|---|
| Update password: Current (req, current_password), New (req, defaults, confirmed), Confirm | always | PUT settings/password (6/min) → toast "Password updated."; other sessions are **not** logged out |
| Login code card (ManageLoginCode.vue) | always | "Make my code"/"Make a new code" → POST, shows 4-digit code once (`newCode`, flash); "Remove code" when enabled → toast "Login code removed." |
| Two-factor card (ManageTwoFactor.vue) | `canManageTwoFactor` | Enable (QR + confirm code); when enabled: recovery codes + Disable (one click, no confirm dialog, ManageTwoFactor.vue:73-81) |

### 5.3 Notifications (settings/Notifications.vue)
Rows = NotificationType filtered by the viewer's capability (NotificationPreferenceController edit): Renewal/Suspension (billing.view), DueOverdue (billing.manage), DeadlineSoon/DeadlineMissed/Monitor/ServiceResume (services.view), FollowUp (clients.view — every role), RotationDue (vault.use), VaultOffboarding (vault.audit). Columns Bell / Daily email checkboxes. "Your account has no email address…" when `!hasEmail`. Save → PATCH → toast "Notification preferences saved."; types the user can't receive are dropped server-side. No error rendering on this page.

### 5.4 Appearance (settings/Appearance.vue)
AppearanceTabs only (light/dark/system, cookie `appearance`). No server write.

---

## 6. OfficeSwitcher (components/kit/OfficeSwitcher.vue) on /dashboard and /reports/*
| Element | Shown when | Does |
|---|---|---|
| Select "All offices" + each `name · city` | user **not** office-restricted (`auth.user.officeId == null`) | `updateQuery({office})`, full prop reload (reloadProps []) |
| Static text office name / "Your office" | restricted user | – (server forces actor office: DashboardController `office_id ??`, CashReportFilters.php:37) |
Options = `page.props.offices` = **active** offices visible to the user (HandleInertiaRequests.php:83-94). Selection is not carried when navigating via sidebar links (hrefs have no ?office). /reports/cash also has its own Office select that resets `account` (reports/Cash.vue:138-143); the sidebar switcher does not reset `account`.

---

## 7. Auth (Fortify; FortifyServiceProvider.php, config/fortify.php: features resetPasswords, emailVerification, 2FA confirm+confirmPassword; **no registration**)

### 7.1 /login (auth/Login.vue)
| Element | Shown when | Does |
|---|---|---|
| status banner | `status` (e.g. after reset) | – |
| flash.error banner | e.g. "This account is deactivated. Contact the owner." after EnsureUserIsActive logout (EnsureUserIsActive.php:21-31) | – |
| Tabs Code (default) / Email & password | always | switching clears code + errors, focuses field |
| Code input (4 digits, password type) | tab code | **auto-submits on the 4th digit**; error shows `errors.code ?? errors.email` |
| Email + Password + "Forgot your password?" | tab password; link when `canResetPassword` | – |
| Remember me | always | – |
| Log in | disabled while processing or (code tab and code incomplete) | POST /login |
Server messages: wrong email/password → Fortify generic "These credentials do not match our records." (unknown email hashed for constant time, :85-91); wrong code → "That code is not right."; inactive (only after correct secret) → "This account is deactivated. Contact the owner." on email or code field (:100-112). 2FA users are sent to /two-factor-challenge for both methods.
Rate limits: email login 5/min per email|IP (:179-181); code login 10/min per IP (:175-177) plus LoginCode limits: 5/min & 20/h per IP, **30/h and 100/day site-wide** → "Code login is paused for a while after too many wrong codes. Log in with your email and password." (LoginCode.php:31-37,72-95).

### 7.2 Others
| Page | Behaviour |
|---|---|
| ForgotPassword | email field → POST /forgot-password (guest, **no throttle middleware**, broker throttle 60 s/email). Unknown email → Laravel default "We can't find a user with that email address." (no lang/en/passwords.php override) |
| ResetPassword | email (prefilled), password + confirm with `passwordRules` attr; ResetUserPassword uses `Password::default()`; guest; no throttle |
| TwoFactorChallenge | OTP (6 digits) or toggle "login using a recovery code"; limiter two-factor 5/min per `login.id` |
| ConfirmPassword | password → POST /user/confirm-password (auth, **no throttle**); confirmation lasts 3 h (auth.password_timeout) |
| VerifyEmail | "Resend verification email" (throttle 6,1), "verification-link-sent" banner, Log out link. Every `verified` route redirects here until verified |
| Inactive users | refused at login; already-logged-in sessions are logged out on the next request (EnsureUserIsActive, web group) with 303 to /login (401 JSON for XHR/file downloads → toast "Your session has ended. Log in again.") |

---

## 8. dev/Ui.vue (/dev/ui)
Reachable only when APP_ENV is `local` **or `staging`** (EnsureDevToolsEnabled.php:19, prioritised before auth: bootstrap/app.php), then auth+verified+`can:view-dev-tools` (= settings.manage → owner). Production → 404 even for the owner. Sidebar link only in a Vite dev build (AppSidebar.vue:220). Page is demo data only, no writes (DevUiController). On a staging server built for production the page is reachable by URL but has no sidebar entry.

---

## 9. QA RISKS (most important first)

| # | Sev | Risk | Where |
|---|---|---|---|
| 1 | High | "Generate a strong password" draws 16 chars from an alphabet with 5 symbols and 8 digits; in production `Password::defaults()` needs a symbol and a number (and uncompromised) → about 30% of generated passwords (≈23% no symbol, ≈9% no digit) are rejected by the server. | admin/Users.vue:111-123 vs AppServiceProvider.php:69-77, UserController.php:127-129 |
| 2 | High | Any role (finance, AM, technical) can delete **their own** account from Profile, though accounts are "created by the owner". `ProfileController::destroy` does not catch `QueryException` (UserController does), so a user referenced by restrictOnDelete FKs (clients.account_manager_id, due_postponements, credential access logs) gets a 500. | ProfileController.php:59-85, components/DeleteUser.vue; compare UserController.php:152-161; migrations …create_clients_table.php:19, …create_due_postponements_table.php:17, …credentials_vault_tables.php:53 |
| 3 | High | Self-lockout: changing your own email on Profile sets `email_verified_at = null`; every app route is behind `verified`, so the user is confined to /settings/profile + verify page until the mail arrives (no mail → stuck). Admin email change does not do this (inconsistent). | ProfileController.php:45-47, web.php:89, UserController.php:100-107 |
| 4 | High | Employee check-in DoS: 30 wrong codes per hour or 100 per day from anywhere blocks `/work/enter` for **all** employees (codes are 4 digits since #16, so the limits match the login code's), and the check runs before the code lookup, so correct codes are refused too. **Mitigated:** owners are notified when the pause starts and can resume check-in from the presence page. Same pattern (by design, email still works) for panel code login. | CodeEntryLimits.php; ResumeCodeEntryController.php; LoginCode.php |
| 5 | Med | Payroll gap in manual entries: UI hides the Salaries category and salary entries from users without `view-salaries`, but the server accepts `category_id` = Salaries on create and lets them reverse a salary entry by id (policy has no payroll check). | ManualEntryController.php:34,59 vs RecordManualEntry.php:54-68, ManualEntryPolicy.php:27-30, ManualEntryController.php:85-93 |
| 6 | Med | Admin Settings: errors for week start, currency label, salary due day, milestone term, suspension days, quiet days and target-API month are never rendered and there is no error toast → e.g. salary due day 30 or an empty number field "does nothing". | admin/Settings.vue:75-135,278-310 (only :149-154,178-183,215-224,270-275 render errors) |
| 7 | Med | Offices "Deactivate" uses `router.patch` with no `onError`; the last-office error ("At least one active office is required.") is swallowed, the dialog just stays open. ConfirmDialog `:processing="false"` → double submits possible. | admin/Offices.vue:74-84,166; OfficeController update |
| 8 | Med | Owner self-demotion / self-restriction: an owner can change their own role (if another active owner exists) or set their own office, with no warning; next request loses /users, /settings etc. No lock on the "last owner" check → two owners demoting each other at once can leave zero owners. Self-delete is only blocked in the controller because `BasePolicy::before` returns true for owners and skips `UserPolicy::delete`'s `! $user->is($model)`. | UserController.php:85-107,140; UserPolicy.php:35-38; BasePolicy.php:14-17; Users.vue:257-298 |
| 9 | Med | Admin "Set password" works on any user incl. self and other owners with no password re-confirmation, does not end the target's sessions/remember tokens, and for self bypasses `current_password` + throttle:6,1 of /settings/password. Own password change also keeps other sessions alive. | UserController.php:123-134; SecurityController.php:51-63; settings.php:22-24 |
| 10 | Med | Account enumeration on /forgot-password ("We can't find a user with that email address."), no throttle middleware on /forgot-password, /reset-password, /user/confirm-password — while login deliberately hides unknown emails. | vendor/laravel/fortify/routes/routes.php:64-70,128-130; no lang/en/passwords.php; FortifyServiceProvider.php:85-91 |
| 11 | Med | Users and Offices tables pass no `total/page/perPage`; DataTable is manual-paging/sorting, so "Page 1 of 2", Next, Rows-per-page and the sortable "User"/"Office" headers change the URL but nothing happens (all rows shown, unsorted). Audit log: choosing 10 rows/page drops `per_page` (DataTable treats 10 as default) and the server falls back to 25. | DataTable.vue:41,82-83,95-104,141-152; Users.vue:176; Offices.vue:102; AuditLogController.php:26-28 |
| 12 | Med | Reconcile: pick "Record it as an adjustment", then change the counted amount so the difference becomes 0 → the fieldset hides but `record_difference` stays true → server error "Enter a reason for the adjustment." for a hidden field. | Reconcile.vue:257-295; ReconciliationRequest.php:26 |
| 13 | Low | Deleting a user (admin or self-delete) never sends the vault offboarding report; only `updated` triggers it. | User.php:88-103 |
| 14 | Low | Missing confirmations on destructive actions: attendance code "Make a new code"/"Remove" (instantly logs the employee out of /work), 2FA "Disable", account "Active" off, office Active checkbox in Edit. User delete/reset use native `window.confirm` (needs Playwright dialog handling). | employees/Show.vue:51-63,203-221; ManageTwoFactor.vue:73-81; Users.vue:136-158 |
| 15 | Low | ConfirmDialog actions without `onError`: session approve/delete, holiday remove, leave cancel → a server error (404 on a stale row, validation) shows nothing. | SessionActions.vue:16-47; Holidays.vue:67-80; Leave.vue:86-99 |
| 16 | Low | Transfers and manual entries lists are capped at 200 rows with no paging or filter; transfers have no balance check (source can go negative). | TransferController.php:33; ManualEntryController.php:37; RecordTransfer.php:39-75 |
| 17 | Low | `SaveAccount` checks `($data['active'] ?? true) === false`; a crafted `active=0`/`"0"` passes the `boolean` rule but skips the "still has a balance" guard. | SaveAccount.php:45 |
| 18 | Low | Sidebar: `navGroups` lacks Follow-ups, Service catalog, Vault access log → they land in a stray "Platform" section between Receivables and Services; active highlight is exact-match only; badge counts can be 5 min stale for changes made by others. | AppSidebar.vue:234-257; useCurrentUrl.ts; SidebarCounts.php:22 |
| 19 | Low | Copy/UX bugs: "Excel export arrives in a later phase." under a working export button; "Choose a income category."; session request message "Choose an active employee." but inactive employees are accepted and listed; holiday on an existing date silently renames it; date pickers cap at the browser's local date, server at Algiers date. | accounts/Show.vue:255; RecordManualEntry.php:55; AttendanceSessionRequest.php:24 + AttendanceSessionController employees(); AddHoliday.php; Transfers.vue:232, Entries.vue:254, Reconcile.vue:204 |
| 20 | Low | Office scope leaks in pickers: New account dialog lists every active office (not `visibleTo`), Users form lists inactive offices; sidebar OfficeSwitcher on /reports/cash keeps a stale `account` filter (in-page select resets it). | AccountController.php:92-97; UserController.php:35-39; OfficeSwitcher.vue:37-41 vs reports/Cash.vue:138-143 |
| 21 | Info | /dev/ui is reachable on **staging** for the owner (by URL; no sidebar link in prod builds). Production → 404. Confirm staging exposure is intended. | EnsureDevToolsEnabled.php:19; AppSidebar.vue:220 |
| 22 | Info | Comments say attendance exports are "Owner only", but finance can download them (policy = view-attendance). Confirm intent. | SessionsExportController.php:15; AttendanceReportController.php:23 |

## 10. Quick automation checklist (per role)
- O: every sidebar item (25 in a dev build, 24 otherwise); all buttons above visible.
- F: no New account/Edit on accounts; Attendance visible with no Add/Edit/Delete/Approve/Check out/Add holiday/Add leave/Save; no Corrections tab; GET /attendance/corrections → 403; any attendance POST → 403; /users,/offices,/settings,/audit-log → 403; Payroll only with the env flag.
- AM: /accounts* → 403, /attendance/* → 403, /dues ok, /dashboard ok (switcher shown).
- T: /dues → redirect to /; /dashboard, /renewals, /contracts, /accounts → 403.
- Restricted user (office_id set): switcher shows office name; /accounts/{other-office id} → 403; transfers list only same-office pairs.
- Inactive user: correct password → "This account is deactivated. Contact the owner."; deactivating a logged-in user → next click lands on /login with that banner.
