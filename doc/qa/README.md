# QA pass: whole app, all four roles (2026-12-04)

What was tested, what broke, and how to re-run it automatically.

| File | What it holds |
|---|---|
| `README.md` (this file) | Results, bugs found, how to run the automated tests |
| `screen-inventory.md` | Every screen as each role saw it in the browser: opens or 403, buttons, tabs, columns, fields, and what each role does **not** see |
| `catalog-1-clients-relationship.md` | From the code, per screen: every element, **when it shows, when it hides**, form rules, messages. Clients, Today, follow-ups, vault, search, notifications |
| `catalog-2-billing-payroll.md` | Same for dues, contracts, renewals, dashboard, forecast, reports, payroll, employees, suppliers, categories |
| `catalog-3-services-monitoring.md` | Same for services (with the status state machine), catalog, deadlines, monitors, unpaid services |
| `catalog-4-money-team-admin-auth.md` | Same for accounts, attendance, users, offices, settings, profile/security, login, and the sidebar × role matrix |

## How it was tested

1. **Browser, by hand and by script** (Playwright MCP). A separate server ran on a copy of the local database, so nothing real was changed. Every screen (54) and every download (18) was opened as **owner, finance, account manager and technical**. For each screen the script recorded the HTTP status, heading, buttons, tabs, columns, fields, how many amounts were on screen, and any JavaScript error.
2. **Main flows by hand**: login, clients, interactions, vault, contract → due → pay → reverse → postpone, admin, mobile width.
3. **Code reading** for the rules the browser cannot show in one sitting (every show/hide condition, every validation rule).

Status tags below: **[seen]** reproduced in the browser, **[code]** found in the code and not reproduced yet.

## What works (seen in the browser)

- **Role access is right everywhere.** 54 screens × 4 roles and 18 downloads × 4 roles all match the role design. Refused pages return 403, and every sidebar shows exactly that role's pages.
- **Technical never sees an amount**: no money figures on any page it can open, including the client tabs, the timeline data and its two Excel exports.
- **No crashes**: 0 server errors in about 16,500 requests and 0 JavaScript errors on the 54 screens.
- **Login**: wrong password shows "These credentials do not match our records." and keeps the email. A wrong 4-digit code shows "That code is not right." and clears the field. Guests are sent to the login page.
- **Clients**: name required; bad mobile number rejected; a logged call can't be in the future ("Set a follow-up instead"); "Last contact" updates.
- **Vault**: secret stored encrypted. Reveal is refused without 2FA, with a link to set it up. High-sensitivity secrets ask for a reason.
- **Money flow**: the contract form gives 3 clear errors when empty. A due is created. Pay requires an account, refuses zero, and asks for confirmation before an overpayment ("…Confirm to record it as a credit"). A partial payment sets the status to *Partial* and updates the balances, and the due can no longer be cancelled. Reverse requires a reason and keeps the history. Postpone requires a reason, refuses the same date, and counts "Postponed 1 time".
- **Mobile (390 px)**: no sideways scrolling on 13 key pages.

## Fix status (branch `qa-fixes`)

The bugs below were fixed on the same day. **[re-checked]** means the browser was used again after the fix, and every other fix is covered by PHP tests. Afterwards, all 937 PHP tests and all 24 browser tests passed.

| Fixed | What changed |
|---|---|
| S1 [re-checked] | Credential addresses must be `http(s)://`. `javascript:` is refused, and a bare host gets `https://`. |
| S2 [re-checked] | Search matches NIFs only for roles that may see them, and the "Company without NIF" filter is offered only to them. |
| S3 [re-checked] | Forgot password gives the same answer for every email. |
| S4 | A monitor can't target, or resolve to, a private, loopback, link-local or metadata address. |
| S5 | Without salary access, a user can't post or reverse an entry under Salaries. |
| S6 | Deleting your own account while records point to it shows a message instead of an error 500. |
| S8 | Setting a user's password signs them out everywhere and clears "remember me". The owner's own session is kept. |
| B1 [re-checked] | The money field replaces its text when tabbed into, pasted into or filled. |
| B2 | The password generator always includes a digit and a symbol. |
| B3 [re-checked] | Main phone accepts landlines. The message reads "Enter a valid Algerian phone number…". |
| B4 [re-checked] | NIF (15 digits), RIB (20 digits) and website are now checked. |
| B5 [re-checked] | Audit log, Users and Offices page and sort on the server. |
| B6 | A deadline can be corrected (date, label, who handles it). |
| B7 | Replace and update service now say clearly when billing was not changed and who can change it. |
| B8 (part) | Postpone is hidden on milestone dues that have no date yet. |
| B11, B12, B13 | Refused actions show their error. Buttons the server would refuse are hidden. |
| U1–U5 [re-checked] | Plain monitor messages, "(N days late)" on renewals, 2FA stated up front, one date and amount format, "Cancel contract" / "Cancel due". |
| U6 | Confirmations for deactivating a catalog item, "Done" on a follow-up, marking a contact "Left", removing notes or files, and resuming a contract. "Notified" is no longer offered once a renewal is confirmed. |
| U9 [re-checked] | The code field keeps digits only. |
| Accessibility | The Client, Role and Office pickers have names. |

**Not changed. These are product decisions, so please decide:**
- **S3 (rate limit):** there is still no rate limit per IP on forgot or reset password. Laravel already sends at most one reset email per address per minute.
- **S5 (balances):** finance can still work out payroll from office balances.
- **S7:** changing your own email still requires verifying it again.
- **B8 (earlier date):** postponing to an *earlier* date is still allowed.
- **B9:** payroll can still close the current month.
- **B10:** a WhatsApp reminder still counts as sent when its link is opened.
- **U7:** a technical user opening `/dues` is still sent to Today.
- **Renewal notifications:** the daily notifications still use the old step text ("5 days after").

## Bugs and risks, most important first

### Security and data exposure

| # | Problem | Where | Tag |
|---|---|---|---|
| S1 | A credential **Address** accepts `javascript:alert(document.domain)` and the page shows it as a clickable link (`<a href="javascript:…" target="_blank">`). Allow only `http(s)://`. | `CredentialRequest` url rule, `CredentialsPanel.vue:187-195` | [seen] |
| S2 | **NIF leaks to roles that may not see it.** Technical and account managers can't see NIFs, but searching part of one (`87654321`) finds the client, in global search and the client list. The "Company without NIF" filter is offered to them too. | `SearchController.php:43`, `ClientIndexQuery.php:126`, `clients/Index.vue:64` | [seen] |
| S3 | **Forgot password tells anyone whether an email has an account** ("We have emailed…" vs "We can't find a user…"). Forgot, reset and confirm-password have no request limit. | Fortify defaults | [seen] / [code] |
| S4 | **Monitor target is any URL**: an owner or technical user can make the server fetch internal addresses, and "Check now" reports what came back. | `MonitorController.php:36`, `HttpRunner.php:19` | [code] |
| S5 | **Salary entries are hidden only in the UI.** A user without salary access can still post a manual entry under "Salaries" or reverse one by id. Finance can also work out the payroll total from office balances, which still include payroll. | `RecordManualEntry.php:54-68`, `ManualEntryPolicy.php:27-30`, `CashReportQuery.php:55` | [code] |
| S6 | Any role can **delete their own account** from Profile. When other records point to that user, the result is a 500 error instead of a message. | `ProfileController.php:59-85` vs `UserController.php:152-161` | [code] |
| S7 | **Changing your own email clears its verified status**, and every page needs a verified email, so the user locks themselves out. | `ProfileController.php:45-47`, `web.php:89` | [code] |
| S8 | **"Set password"** on Users needs no password re-check and does not sign the user out elsewhere. | `UserController.php:123-134` | [code] |

### Wrong behaviour

| # | Problem | Where | Tag |
|---|---|---|---|
| B1 | **Money field appends instead of replacing.** Tab into "Amount received" and type `7000`: the field becomes `12000,007000`. On focus the field rewrites its own text, which drops the browser's select-all. Paste and `fill()` do the same. Nothing wrong is saved (the value becomes "no amount"), but users get a confusing error. Fix: select the text again after the rewrite. | `components/kit/MoneyInput.vue:70-75` | [seen] |
| B2 | **"Generate a strong password" fails the production password rules about 1 time in 3** (34% in 200,000 tries): 16 characters often have no digit or no symbol. | `admin/Users.vue:111-123` vs `AppServiceProvider.php:69-77` | [seen] |
| B3 | **Landlines are rejected** for "Main phone", whose own hint says "The company line": `021 23 45 67` gives "Enter a valid Algerian mobile number". | `Phone.php:45` | [seen] |
| B4 | **No format check** on NIF, RIB or website: `abc`, `123` and `not a site` were saved. (An NIF is 15 digits and a RIB 20.) | Client request | [seen] |
| B5 | **Table controls that do nothing**: on Audit log, "10 per page" still shows 25 rows. On Users and Offices, paging and sorting don't change the list. | `AuditLogController.php:26-28`, `DataTable.vue:95-152` | [seen] / [code] |
| B6 | **A deadline can't be corrected** (date or person in charge) from the UI: the PATCH route exists but no screen calls it, and adding a second one is refused. | `DeadlineController.php:92-105`, `SaveDeadline.php:27` | [code] |
| B7 | **"Replace service" can keep billing the old, ended service** (technical user, or "Move billing" unticked), and the message only says "Service replaced." | `ReplaceService.php:62-64`, `ChangeServiceStatus.php:172` | [code] |
| B8 | **Postpone** shows on milestone dues that have no date, then always fails. It also accepts an *earlier* date, which is still logged as "postponed". | `DuePolicy.php:28-31`, `PostponeDue.php:36-52` | [code] |
| B9 | **Payroll can close the current, unfinished month.** After that, a raise dated in that month is refused. | `CloseController.php:55-57` | [code] |
| B10 | A **WhatsApp reminder counts as sent** as soon as the link is built, even if WhatsApp is closed without sending. | `BuildDueReminder.php:64-79` | [code] |
| B11 | **Admin Settings and Offices hide their errors**: a bad salary day, currency label and so on just fails to save, with no message. | `admin/Settings.vue:75-135`, `admin/Offices.vue:74-84` | [code] |
| B12 | **Buttons the server then refuses**: rename a system category, delete a supplier still in use, decline a part-paid renewal. | `categories/Index.vue:127-133` and others in catalog 2 | [code] |
| B13 | **Silent failures**: "Done" on a follow-up, marking a contact "Left" and pinning in the timeline show nothing when the server refuses. | `clients/Show.vue:213-234`, `followUps/Index.vue:30-36` | [code] |

### Clarity and usability

| # | Problem | Tag |
|---|---|---|
| U1 | The Today page "Monitors not up" card shows a raw technical error to users: `cURL error 28: Connection timed out … (see https://curl.se/libcurl/…)`. | [seen] |
| U2 | Renewals row reads "renews 10 Nov 2026 · 5 days after" on 3 Dec: the label names the reminder step, not how late it really is. | [seen] |
| U3 | Reveal asks for the reason first and only then says 2FA is required. The server already knows, so say it up front. | [seen] |
| U4 | Mixed formats: the amount field shows `12000,00` but the app prints `12,000.00`, and dialogs say `2026-12-04` where the rest of the app says `04 Dec 2026`. | [seen] |
| U5 | The contract page has **two "Cancel" buttons** (cancel the contract, cancel the due). Name them "Cancel contract" and "Cancel due". | [seen] |
| U6 | No confirmation before: deleting a note or file, deactivating a catalog item, "Done" on a follow-up, resuming a contract, "Mark notified" (which can also undo a *Confirmed* renewal). | [code] |
| U7 | Technical opening `/dues` is silently sent to Today, while every other refused page shows 403. | [seen] |
| U8 | Many clients share one placeholder phone number, and on the clients filter bar most of the space is empty. | [seen] |
| U9 | The 4-digit code field accepts letters on desktop. | [seen] |

### Accessibility (also makes tests simpler)

- The client page sections (Overview, Timeline, Billing…) are buttons inside a `nav`, not real tabs.
- These pickers have **no accessible name**: Client (contract form), and Role and Office (new user form). Screen readers can't name them, and tests can't find them by label.

## Automated tests: two layers, one table each

The goal is to keep it simple: **one table per layer**, and you add a line when you add a screen.

### Layer 1: access rules, no browser (about 10 s, runs in CI)

`tests/Feature/RoleMatrixTest.php` holds **one row per screen or download**: `'/catalog' => 'O'` means only the owner may open it, and everyone else must get 403. It covers 69 routes × 4 roles. When a rule breaks, the message is plain: `/catalog: finance got 403, expected 200`. It runs with the normal PHP suite, so CI checks it on every pull request.

```bash
php artisan test tests/Feature/RoleMatrixTest.php
```

### Layer 2: what each role sees, in a real browser (about 30 s)

| Spec | What it proves |
|---|---|
| `auth.setup.ts` | Logs in once per role and keeps the session (fast) |
| `visibility.spec.ts` | One table: each role's **exact** sidebar. Every sidebar page opens without errors. Technical never sees an amount and gets 403 on the money pages |
| `smoke.spec.ts` | Login, wrong password, wrong code, guests redirected |
| `clients.spec.ts` | CSV import preview, client validation, client creation |
| `contracts.spec.ts` | Contract validation, then contract → partial payment → reversal |
| `admin-screens.spec.ts` | Owner opens the admin screens |

Run it against a **test database** with the demo accounts. `DemoSeeder` now also creates `tech@khazna.test`, the technical role.

```bash
php artisan migrate:fresh --seed --seeder=DemoSeeder   # on a test database only
php artisan serve --port=8000
E2E_BASE_URL=http://127.0.0.1:8000 npm run test:e2e
```

Other accounts: `E2E_OWNER_EMAIL`, `E2E_FINANCE_EMAIL`, `E2E_MANAGER_EMAIL`, `E2E_TECHNICAL_EMAIL`, `E2E_PASSWORD`.

### Rules that keep tests easy

- **Access** (who may open what) belongs in the PHP matrix, not the browser. It is 100× faster.
- **Visible or hidden** belongs in a table in `visibility.spec.ts`.
- Use **one spec per real flow** (pay, renew, offboard…), and don't test the same thing twice.
- Find elements the way a user does: `getByRole`, `getByLabel`, and `{ exact: true }` when labels overlap ("Name" vs "Legal name").
- Money fields take `fill()` like any other field (bug B1 is fixed, and `contracts.spec.ts` would catch it coming back).

### Next flows worth automating

Postpone and overpay; service status changes (the state machine table is in catalog 3); vault reveal with 2FA; payroll month-close; renewal decline; one test per security fix (S1, S2, S5) so they stay fixed.
