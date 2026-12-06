# QA catalog A: Relationship area (clients, follow-ups, today, work, vault, search, bell, user menu)

Derived from code at `main` (9847aa5). All paths relative to repo root. "O/F/AM/T" = owner / finance / account_manager / technical.

## 0. Ground rules

**Where the frontend reads permissions:** `page.props.auth.user.abilities['<cap>']` (built in `app/Http/Middleware/HandleInertiaRequests.php:73-83`, read in `resources/js/components/AppSidebar.vue:232`). Not `auth.can`. Extras in the same map: `view-salaries`, `view-attendance`, `manage-attendance`, `record-history`. Most pages in this area don't read the shared map. They use per-page props (`canCreate`, `client.abilities.*`, `vault.canUse`, …) that the controller computes.

**Capability matrix for this area** (`app/Enums/Role.php:33-67`):

| Capability | O | F | AM | T | Used for |
|---|---|---|---|---|---|
| clients.view | Y | Y | Y | Y | open clients list/show, search, export, attachments download |
| clients.manage | Y | Y | Y | – | create/edit/delete client, contacts, file upload/delete, Data quality |
| clients.import | Y | Y | – | – | CSV import |
| clients.legal | Y | Y | – | – | NIF/NIS/RC/AI/RIB read+write |
| notes.manage | Y | Y | Y | Y | notes, interactions, follow-ups, past events |
| services.view | Y | Y | Y | Y | Services tab, services in search, Today deadlines/monitors |
| services.create | Y | – | Y | Y | "Add service" on client Services tab |
| services.manage | Y | – | – | Y | "Suspend…" on Today |
| billing.view | Y | Y | Y | – | Billing tab, money columns, statement, Today renewals/overdue/suspensions |
| billing.manage | Y | Y | – | – | "Payments before Khazna" (record-history) |
| audit.view | Y | – | – | – | timeline pin / redact |
| vault.use | Y | flag | flag | flag | credentials list + actions + reveal (per-user `vault_access` flag, `app/Models/User.php:138-151`) |
| vault.audit | Y | – | – | – | vault access log, offboarding page |

**Server refusals:** there's no custom error page (`bootstrap/app.php:33-41`). A 403/404 on an Inertia visit shows Laravel's default error HTML in Inertia's modal. JSON endpoints (`/search`, `/clients/{id}/timeline`, `/notifications`, `/credentials/{id}/reveal`) return JSON errors. Flash messages show as toasts via `resources/js/components/kit/Toast.vue` (success/error/warning/info). **Nothing renders `page.props.errors` globally.** A validation error from a bare `router.post/delete` (no `useForm`) is therefore silent.

**Sidebar** (`resources/js/components/AppSidebar.vue:74-230`): Today (all) · Clients (all, no ability) · Follow-ups (`notes.manage`, so all four roles) · Vault access log (`vault.audit`, so owner only). Follow-ups and Vault access log have no `navGroups` entry (`:234-257`), so both land under a generic "Platform" heading between Receivables and Services (`NavMain.vue:26`).

---

## 1. Clients list: `GET /clients` (`clients.index`)

**Server:** `ClientController@index` → `authorize('viewAny')` = clients.view (`ClientController.php:67`, `ClientPolicy.php:12-15`). All four roles get in. Same list for everyone; only money columns vary (`ClientIndexQuery.php:41-50`).

| Element | Shown when | Hidden when | Does |
|---|---|---|---|
| Export button | always (`Index.vue:103`) | – | `GET /clients/export` → xlsx with current filters. Server: clients.view (`ClientsExportController.php:20`). Columns: ID, Name, Contact, Phone, Email, Address, Notes, Code, Legal name, Status, Wilaya (no legal IDs, no money) |
| "Data quality" button | `canCreate` = clients.manage (`Index.vue:104-108`) | T | link `/clients/data-quality` |
| "Import CSV" button | `canImport` = clients.import (`Index.vue:109-113`) | AM, T | link `/clients/import` |
| "New client" button | `canCreate` (`Index.vue:114-116`) | T | opens ClientFormDialog (§2.F1) |
| Search box | always (`Index.vue:120-123`), placeholder "Name, code, NIF, contact or phone" | – | `?q=` matches name, code, legal_name, contact name. If digits are present (code pattern `C-0012` excluded), also phone, **NIF** and contact phone (`ClientIndexQuery.php:107-130`) |
| Status filter | always (`:126-145`) | – | `?lifecycle=prospect|active|former` |
| Tag filter | `allTags.length > 0` (`:146-163`) | no tags exist | `?tag=<id>` |
| Wilaya filter | `wilayas.length > 0` (`:164-181`) | no client has a wilaya | `?wilaya=` |
| Source filter | always (`:182-198`) | – | `?source=` |
| Missing-data filter | always (`:199-218`; options `:61-65`) | – | `?missing=phone` (null or a phone shared by ≥3 clients), `contacts` (no current contact), `nif` (kind=company with empty NIF) |
| Columns Client/Status/Phone/Last contact/actions | always (`:47-59`) | – | Client cell links `/clients/{id}`, shows code and tag chips |
| Columns "Owes", "Next due" | `canSeeMoney` = billing.view (`:51-56`) | T | open-in balance and earliest open due date. Values are null server-side for non-billing users (`ClientRowData.php:51-73`) |
| "Open" button | always (`:282-284`) | – | link to show |
| Delete (trash) icon | `row.abilities.delete` = clients.manage (`:285-299`) | T | opens ConfirmDialog "Soft-delete X? Their history stays." (`:318-326`) → `DELETE /clients/{id}` |
| Empty state | 0 rows (`:229-230`) | – | "No clients match" |
| Sorting | name, lifecycle columns | – | allowed sorts: name, code, lifecycle, created_at. per_page 10/25/50 (`ClientFiltersData.php:14,44`) |

**Delete outcome** (`ClientController.php:181-192`, `DeleteClient.php:17-42`):
- Success: redirect to `/clients`, toast "Client deleted." (soft delete).
- Refused, with error toast and the dialog closing, when the client has:
  - an open (pending/partial) due or an active/paused contract: "This client still has open dues or live contracts…"
  - a live service: "…still has live services. End them first."
  - any credential: "…still has credentials in the vault. Hand them over or remove them first."

## 2. Client page: `GET /clients/{id}` (`clients.show`)

**Server:** `authorize('view')` = clients.view (`ClientController.php:93`). Soft-deleted or unknown id gives 404 (route binding). Tabs come from the props (`Show.vue:128-143`). `?tab=` is honoured only if that tab exists for the viewer, otherwise Overview (`:145-153`). The tab is written back to the URL (`:158-163`).

### 2.1 Header, facts, banners

| Element | Shown when | Hidden when | Does |
|---|---|---|---|
| "Edit" | `client.abilities.update` = clients.manage (`Show.vue:270-276`) | T | ClientFormDialog in edit mode (§F1) → `PATCH /clients/{id}` |
| "Statement PDF" | `billing` prop non-null = billing.view (`:277-283`) | T | PeriodPdfDialog → `GET /clients/{id}/statement` (route `can:view-billing`, `routes/web.php:138`) |
| "All clients" | always (`:284-288`) | – | back to list |
| Code, lifecycle badge, kind | always (`:295-300`) | – | lifecycle is automatic: Prospect on create (`CreateClient.php:26`), then refreshed by contracts. Not editable |
| Legal name | `client.legalName` (`:301`) | empty | – |
| "part of <group>" | `client.parent` (`:304-311`) | no parent | links to the parent client |
| Tag chips | always (`:312`) | – | – |
| Fact "Client since" | always (`:316-321`) | – | "Not recorded" when null |
| Facts "Owes now", "Paid in total" (+ "incl. X before Khazna"), "Next due" | `billing` (`:322-359`) | T | "Owes now" turns amber when > 0. "Before Khazna" line only if historical payments exist. "None" when there's no next due |
| Facts "Last contact", "People" | always (`:360-373`) | – | "Never logged" when there are no interactions. People = current contacts only |
| Warning banner(s) | a note of kind=warning exists (`:376-395`) | none | warnings are always pinned (`AddNote.php:29`) |
| Warning trash icon | `warning.abilities.delete` = **owner only** (`NotePolicy.php:22-25`; `:386-394`) | F, AM, T | `DELETE /notes/{id}` **with no confirmation**. Toast "Note removed." |

### 2.2 Quick-log bar (Called / WhatsApp / Meeting / Note / Decision / Warning / Past event)

Shown when `client.abilities.annotate` (= notes.manage, so all roles) **and** tab is Overview or Timeline (`Show.vue:418-452`). Hidden on the other tabs.

| Button | Opens | Endpoint |
|---|---|---|
| Called / WhatsApp / Meeting | InteractionDialog with that channel preset (§F4) | `POST /clients/{id}/interactions` |
| Note / Decision / Warning | NoteDialog with that kind preset (§F3) | `POST /clients/{id}/notes` |
| Past event | PastEventDialog (§F5) | `POST /clients/{id}/history` |

### 2.3 Overview tab

| Element | Shown when | Hidden when | Does |
|---|---|---|---|
| "Open follow-ups" card | `followUps.length > 0` (`Show.vue:457-505`) | none open | lists all open follow-ups of this client, any assignee. Date turns red when overdue |
| "Done" per follow-up | always inside the card. **No ability check in the UI** (`:496-501`) | – | `POST /interactions/{id}/complete`. Server needs notes.manage (`InteractionPolicy.php:12-15`), which all roles have. Toast "Follow-up done.". Can't be undone |
| "Key moments" card | always (`:507-539`) | – | importance ≥3 events, audience-filtered. "Full timeline" switches tab |
| Key moments empty state | no key events (`:533-538`) | – | "No key moments yet" |
| "Pinned notes" card | a non-warning pinned note exists (`:541-559`) | none | shows kind · author · date · "edited". **No unpin, edit or delete control for anyone** |
| Details card | always (`:563-641`) | – | phone, email, website (plain text, not a link), address/city/wilaya, industry, "Came through: <source> (<referred-by link>)" |
| Legal identifiers (NIF…RIB) | `client.legal` non-null = clients.legal (`:618-629`; server nulls it, `ClientShowData.php:91-97`) | AM, T | only non-empty values are printed |
| "No way to reach this client is recorded yet." | no phone, no email, 0 current contacts (`:630-639`) | any present | – |
| "About" card | `client.notes` set (`:642-647`) | empty | – |

### 2.4 Timeline tab (`components/clients/ClientTimeline.vue`)

Loads JSON from `GET /clients/{id}/timeline` (server: `view` client, `ClientTimelineController.php:20`). The audience filter runs in SQL (`ClientTimelineQuery.php:93`). Billing events never reach non-billing users. The Billing category chip is removed for them (`ClientController.php:138-141`).

| Element | Shown when | Hidden when | Does |
|---|---|---|---|
| Category chips | per `eventCategories` (`ClientTimeline.vue:228`) | "Billing" chip for T | `categories[]=` filter, reloads |
| "Key moments only" | always (`:253`) | – | `key=1` |
| Search | always (`:257-262`) | – | `q=` on summary, debounced 300 ms |
| Pinned block | `pinned.length > 0` (`:269`) | – | pinned events, audience-filtered |
| Error line | load failed (`:286`) | – | – |
| Empty state "Nothing here yet" | not loading, 0 events, no error (`:294`) | – | – |
| Event link | `event.link` (`:355`) | – | contract page (billing users only) or `/services/{id}` (services.view) |
| Pin / Unpin icon | `event.abilities.pin` = audit.view, **owner** (`:401`; `ClientEventData.php:73`) | F, AM, T | `POST /timeline/{id}/pin {pinned}`. No toast. Server: `moderateTimeline` + the event must be visible to the actor, else 404 (`ClientTimelineController.php:40-66`) |
| Remove (trash) icon | `abilities.redact` = owner and not already redacted (`:424`) | others; redacted rows | FormDialog "Why" → `POST /timeline/{id}/redact {reason}` (required, ≤500). Toast "The entry was removed from the timeline." |
| "Older events" | `nextCursor` (`:442`) | last page | cursor pagination, 50 per page |
| Auto-reload | every successful Inertia visit (`:134-137`) | – | – |
| Pin/redact buttons | hover/focus only (opacity-0) | – | QA: hover each row to see them |

### 2.5 Services tab

Shown when `services` prop is non-null = services.view (all roles) (`Show.vue:131-138`, `ClientController.php:108-110`). The label shows the live count.

| Element | Shown when | Hidden when | Does |
|---|---|---|---|
| "Add service" | `form` non-null = services.create (`ClientServices.vue:120`, `ClientController.php:134`) | F | opens the service dialog (`:232`) → `POST /clients/{id}/services` |
| Empty state "No services yet" | 0 services (`ClientServices.vue:125-127`) | – | – |
| Ended services `<details>` | ended exist (`:197`) | – | collapsed list |
| Service rows | link `/services/{id}` | – | legacy badge, identifier, supplier, "paid through" |

### 2.6 Billing tab

Shown when `billing` non-null = billing.view (O, F, AM) (`Show.vue:139`).

| Element | Shown when | Hidden when | Does |
|---|---|---|---|
| Contracts list | contracts exist (`:670-719`) | – | visibleTo(actor). Links `/contracts/{id}` |
| Contracts empty state | none (`:720-725`) | – | "No contracts yet" |
| "Payments before Khazna" | `canImportHistory` (= billing.manage: O, F) **and** contract cycle ≠ once (`:705-715`) | AM; one-off contracts | PastPaymentsDialog → `GET /contracts/{id}/past-periods`, `POST /contracts/{id}/past-payments` (server: contract update + recordHistory, `ClientHistoryController.php:49-50,86-87`) |
| "Add due" | `canCreateDue` = billing.view (`:734-741`) | – | ManualDueDialog → `POST /clients/{id}/dues` (DueRequest: direction, kind, due_on Y-m-d, amount_cents 1..99999999999999, description ≤1000). Toast "Due created." |
| Open dues (DueRow + DueActions) | open dues (`:743-755`) | – | Pay / Postpone / Remind / Advance / Settle-before-Khazna / Adjust / Cancel, each shown per `due.abilities.*` (`DueActions.vue:49-112`, `DueRowData.php:75-81`). Cancel only if nothing has been paid. Adjust only for billing.manage on a recurring-contract due |
| Open dues empty state | none (`:756-761`) | – | "No open dues" |
| "Only payments into your office's accounts are listed." | `auth.user.officeId` set (`:766-772`) | unrestricted user | – |
| Payment history (last 50) | payments exist (`:774-786`) | – | Receipt link if `hasReceipt`. Reverse if `canReverse` (`PaymentHistoryItem.vue:62-85`) |
| Payments empty state | none (`:787-792`) | – | "No payments yet" |

### 2.7 Contacts tab (label = current contacts count)

| Element | Shown when | Hidden when | Does |
|---|---|---|---|
| "New contact" | `client.abilities.update` = clients.manage (`Show.vue:799-803`) | T | ContactDialog (§F2) → `POST /clients/{id}/contacts` |
| Contact card | current (`leftOn` null) contacts (`:805-891`) | – | badges Main / Billing / Technical / Decides. Phone. "WhatsApp" link (`wa.me/<213…>`) only if `phoneIsWhatsapp && phone` (`:845-855`) |
| "Edit" / "Left" | `client.abilities.update` (`:870-889`) | T; never on former contacts | Edit → `PATCH /clients/{id}/contacts/{cid}`. Left → ConfirmDialog "Left the company" (`:1076-1082`) → `POST …/left` (left_on = today). Toast ":name is marked as having left." |
| Empty state | 0 current contacts (`:893-898`) | – | "No contacts yet" |
| "No longer there" card | former contacts exist (`:900-916`) | – | name · job · "left <date>", read-only |

### 2.8 Files tab (label = count)

| Element | Shown when | Hidden when | Does |
|---|---|---|---|
| Upload card (file + kind + Upload) | `client.abilities.update` (`Show.vue:921-958`) | T | Upload is disabled until a file is chosen or while processing. `POST /clients/{id}/attachments` (§F6). Toast "File added." |
| Download icon | always (`:986-995`) | – | `GET /attachments/{id}`. Server: clients.view (`AttachmentPolicy.php:11-14`). Stored MIME + nosniff. 404 if the file is missing on disk |
| Remove icon | `file.canDelete` = clients.manage (`:996-1005`) | T | `DELETE /attachments/{id}` **with no confirmation**. Soft delete. Toast "File removed." |
| Empty state | 0 files (`:1010-1015`) | – | "No files yet" |

### 2.9 Credentials tab (label = `Credentials (<count>)` for **everyone**)

Server data: `VaultPanel::forClient` (`app/Support/Vault/VaultPanel.php:22-35`). Users without vault.use get only a count, never the list (VLT-05). Component: `components/credentials/CredentialsPanel.vue`.

| Element | Shown when | Hidden when | Does |
|---|---|---|---|
| "Vault is not configured…" warning | `!vault.configured` (no VAULT_KEY) (`CredentialsPanel.vue:95-103`) | key set | – |
| Locked card "N credentials (no access)" / "No credentials." | `!vault.canUse` (`:105-115`) | vault users | count only |
| "Ended service" handover banner | service page only: `serviceEnded` and credentials exist (`:119-131`) | client page | – |
| "Add" | vault.canUse. **Disabled** when not configured (`:140-145`) | – | CredentialFormDialog (§F7) → `POST /clients/{id}/credentials`. Toast "Credential stored. Its secret is encrypted." |
| Row badges | kind always. "High" if sensitivity=high (`:166`). "Change due" if `rotationDue` (`:171`). "Expired" if `expired` (`:176`) | – | – |
| Row meta | username, **url as clickable href** (`:187-195`), service name (client page only, `:196-202`), owner, "Secret from", "Change by", "Expires" | – | – |
| "Reveal" | not `serviceEnded`. Disabled when not configured (`:234-241`) | – | RevealDialog (§F8) |
| "Hand over" | `serviceEnded` (service page) (`:225-233`) | client page | RevealDialog with reason "handover". After a reveal, Remove is pre-ticked "Handed over" |
| Edit (pencil) | vault.canUse (`:242-248`). **Not disabled** when unconfigured | – | CredentialFormDialog edit (no secret field) → `PATCH /credentials/{id}`. Toast "Credential updated." |
| Change secret (refresh icon) | disabled when not configured (`:249-257`) | – | ChangeSecretDialog → `PUT /credentials/{id}/secret`. Toast "Secret changed." |
| Remove (trash) | vault.canUse (`:258-265`) | – | RemoveCredentialDialog (checkbox "Handed over", note ≤500) → `DELETE /credentials/{id}`. Toast "Credential removed." |
| Empty state | vault user, 0 credentials (`:270-275`) | – | "No credentials yet" |

Server mirrors the UI: `CredentialPolicy` needs vault.use. view/update/delete also need the client to exist (`CredentialPolicy.php:16-39`). Store also needs `view` on the client and VAULT_KEY (`CredentialController.php:25-35,113-118`).

### Forms (client page)

**F1. Client form** (`components/clients/ClientFormDialog.vue`, `app/Http/Requests/Clients/ClientRequest.php:34-67`)

| Field | Req | Rules | UI condition |
|---|---|---|---|
| name | **required** | string ≤255 | – |
| kind | sometimes | enum ClientKind | default `company` |
| legal_name | opt | ≤255 | shown only if kind=company (`ClientFormDialog.vue:210`) |
| parent_id ("Part of a group") | opt | exists, not deleted, ≠ self; no A↔B cycle ("That client is part of this one's group…") | – |
| phone | opt | **ValidAlgerianPhone**: mobile only, national `^[567]\d{8}$`; accepts 0…, +213…, 00213…, 213(0)…; stored `213XXXXXXXXX` (`app/Support/Phone.php:13-50`). Msg "Enter a valid Algerian mobile number, for example 0550 12 34 56." Landlines (021…) are rejected | – |
| email | opt | email ≤255, lowercased | – |
| website | opt | ≤255, free text | – |
| preferred_language | sometimes | enum Language | default fr |
| wilaya / city | opt | ≤64 / ≤255 | – |
| address | opt | ≤1000 | – |
| client_since | opt | Y-m-d, ≤ today (Algiers). Msg "\"Client since\" cannot be in the future." | `max=today` uses **browser** date |
| client_since_precision | required_with client_since | day/month/year. Msg "Say how precisely the date is known." | – |
| source | opt | enum ClientSource | – |
| referred_by_client_id | opt | exists, ≠ self ("A client cannot refer itself.") | shown only if source=referral (`:361`) |
| industry | opt | ≤255 | – |
| tags | sometimes | array ≤20, each ≤50, distinct | chip input, case-insensitive dedupe |
| nif/nis/rc/ai/rib | opt | ≤32 each, uppercased, spaces/dots/dashes stripped | shown only if `canEditLegal` and kind=company (`:420`). Stripped from the payload when `!canEditLegal` (`:134-138`). Server ignores them without clients.legal (`ClientAttributes.php:56-63`) |
| notes ("About") | opt | ≤5000 | – |

Outcomes: create redirects to the new client with toast "Client created.". Edit redirects back to the client with "Client updated.". The timeline records field **names** only (`UpdateClient.php:40-48`). Errors show inline for name/phone/email/client_since/precision/referred/parent. Others appear in the FormDialog summary.

**F2. Contact** (`ContactRequest.php:23-33`): name **required** ≤255; job_title ≤255; is_primary / is_billing / is_technical / is_decision_maker / phone_is_whatsapp bool (WhatsApp defaults to on); phone ValidAlgerianPhone (same rule as above); email ≤255; preferred_language enum; notes ≤2000. Primary moves to the new one, and the first contact gets it by default (`SaveContact.php:16,54,78`). A contact from another client gives 404 (`ClientContactController.php:29`). Toasts "Contact added." / "Contact updated.".

**F3. Note** (`NoteRequest.php:22-24`): kind **required** on POST (note/decision/warning; runbook rejected), prohibited on PATCH; body **required** ≤5000; pinned bool. The "Pin it on the overview" checkbox is hidden for warnings, which are always pinned. Toast "Saved.".

**F4. Interaction** (`InteractionRequest.php:25-33`, `LogInteraction.php:27-58`):
- channel **required** (call, whatsapp, email, meeting, visit, sms, other).
- direction **required** (outbound "We did" / inbound "They did").
- contact_id optional, must belong to the client ("Choose one of this client's contacts.").
- occurred_at optional (`Y-m-d\TH:i`), at most now + 5 min ("An interaction cannot be in the future…").
- summary **required** ≤255 ("Say in one line what was said.").
- details ≤5000.
- outcome optional (positive, neutral, negative, no_answer).
- follow_up_on: ≥ today ("A follow-up is today or later.").
- follow_up_user_id: an active user; defaults to the actor. The picker only appears once a date is set.
- Toast "Interaction logged.".

**F5. Past event** (`HistoryMilestoneRequest.php:22-25`; `RecordHistoryMilestone.php:33-34`): title **required** ≤200; date **required** Y-m-d, not in the future (checked in the action); precision **required** day/month/year (default year); description ≤2000. Toast "Past event added.".

**F6. Attachment** (`AttachmentRequest.php:24-25`): file **required**, ≤20 MB, one of pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx,ppt,pptx,txt,csv,zip; kind **required** (contract_scan, spec, design, screenshot, document, other).

**F7. Credential** (`CredentialRequest.php`, `CredentialInput.php:22-43`):
- label **required** ≤255.
- kind **required** (login, ssh_key, api_key, recovery_codes, auth_code, certificate, secure_note; multiline kinds get a textarea).
- service_id optional, must be this client's service ("Choose one of this client's services."). The picker shows only on the client page and only if the client has services.
- url ≤500, **free text, no scheme check**.
- username ≤255.
- owner **required** (us/client).
- sensitivity **required** (normal/high). Choosing High pre-fills rotation with `vault.suggested_rotation_days` (180) if it was empty.
- rotate_every_days 1..3650.
- expires_on Y-m-d.
- secret: **required** ≤16000 on create, **prohibited** on edit. Never flashed back (`bootstrap/app.php:40`). "Generate" makes a 20-character password.
- Change secret: secret **required** ≤16000 ("Enter the new secret, or generate one.").

**F8. Reveal** (`RevealDialog.vue`, `RevealCredential.php:38-77`, `RevealRefused.php:16-44`). Server checks in this order:
1. Vault not configured → 503.
2. No vault.use, or client deleted → 403 "You do not have vault access."
3. No 2FA → 403. The dialog shows "Set up two-factor authentication" linking `/settings/security`.
4. Password not confirmed in the last 15 min → 423. The dialog shows a password step → `POST /user/confirm-password`, then retries.
5. High sensitivity with no reason → 422 reason step. For high sensitivity the UI asks the reason first, before any request.
6. Rate limit: more than 30 reveals in the last hour → 429.
7. Decrypt error → 500.

Every refusal and every reveal writes an access-log row. The secret is shown for `vault.show_seconds` (30 s) with a countdown, Copy and "Hide now", then the dialog closes.

---

## 3. Client import: `GET /clients/import`, `POST /clients/import/preview`, `GET /clients/import/{token}`, `POST /clients/import/confirm`, `GET /clients/import/template`

**Server:** every action does `authorize('import')` = clients.import (O, F) (`ClientImportController.php:31,40,79,105,154`). Others get 403; the button is already hidden on the list. The preview token belongs to its uploader: another user gets 404 (`:94-96,124-126`). It lasts 30 minutes.

| Element | Shown when | Does |
|---|---|---|
| Upload card (FileInput + "Preview"/upload) | no `preview` (`Import.vue:89`) | Button disabled with no file or while processing (`:112-113`). `POST /clients/import/preview`. File **required**, ≤5 MB, .csv/.txt (`ClientImportRequest.php:20`) |
| "Download template" | no preview | `GET /clients/import/template` (UTF-8 BOM CSV: name,contact,phone,email,address,notes) |
| File errors | parse failure | "The file must be UTF-8…", "The CSV is missing the required column: name, phone", "The file has no data rows.", "This does not look like a CSV…" (`ParseClientCsv.php:29-202`) |
| Preview: stats + row table | `preview` set (`Import.vue:158+`) | rows Ready / Duplicate / Invalid. Row rules: name **required** ≤255; **phone required** and a valid mobile; email valid; address ≤1000; notes ≤5000; duplicate phone within the file ("Same phone as line N") or an existing client ("A client with this phone already exists: X") |
| "Upload another" | preview | back to `/clients/import` |
| "Import N clients" | preview. Disabled when validCount=0 or confirming (`:192-195`) | `POST /clients/import/confirm {token}`. One-shot (`Cache::pull`). Redirects to `/clients` with "Imported N clients." (+ "K skipped because the phone number was added in the meantime."). Errors: "This import preview expired. Upload the file again.", "There are no valid rows to import.", "This import was already confirmed or has expired." |

## 4. Data quality: `GET /clients/data-quality`, `POST /clients/data-quality/clear-phone`

**Server:** `abort_unless(can('create', Client))` = clients.manage (O, F, AM). T gets 403 (`DataQualityController.php:27,131`).

| Element | Shown when | Hidden when | Does |
|---|---|---|---|
| "Numbers shared by several clients" | any phone used by ≥3 clients (`DataQuality.vue:88`; threshold `ClientIndexQuery.php:17`) | none | per number: client count and a "Remove from all" button (`:116`) |
| "Remove from all" | per number | – | ConfirmDialog "Remove this number" (`:268-272`) → `POST …/clear-phone {phone}`. Server: phone **required** ≤20 and must still be a placeholder, else **422 error page**. Toast "The number was removed from N clients." Each change is recorded on that client's timeline |
| Tile "No real phone" (count) | always (`:125`) | – | link `/clients?missing=phone` |
| Tile "No contact person" | always (`:136`) | – | link `/clients?missing=contacts` |
| Tile "Company without NIF" | `withoutNifCount !== null` = clients.legal (`:147-148`) | AM | link `/clients?missing=nif` |
| "Possibly entered twice" | names equal after normalising (`:160`) | none | links to each client |
| "Services brought over from old contracts to classify" | services.view and legacy services exist (`:189`) | – | "Classify" button only with catalog.manage (owner) (`:202`) |
| "Contract lines without a service" | billing.view and such lines exist (`:231`) | – | links to contract and client |

## 5. Follow-ups: `GET /follow-ups` (`follow-ups.index`)

**Server:** `abort_unless(can('annotate'))` = notes.manage (all roles) (`ClientInteractionController.php:35`). The list is your own by default. **Owner only:** `?user=<id>` or `?user=all`. For anyone else `?user=` is silently ignored (`:37-39`). Limited to 500 rows. Follow-ups of deleted clients are excluded.

| Element | Shown when | Hidden when | Does |
|---|---|---|---|
| "Whose follow-ups" select | `users.length > 0` = owner (`followUps/Index.vue:47-67`) | F, AM, T | Everyone or one active user (`updateQuery`) |
| Sections Overdue / Today / Coming up | always (`:70-132`) | – | split by Algiers date. The Overdue title turns red when non-empty |
| Assignee name | `selectedUser === 'all'` (`:114-116`) | – | – |
| Empty states | per section (`:129-131`) | – | "Nothing overdue." / "Nothing planned for today." / "Nothing planned yet." |
| "Done" | every row (`:120-125`) | – | `POST /interactions/{id}/complete`. Anyone with notes.manage can close **anyone's** follow-up (`InteractionPolicy.php:11-15`). Toast "Follow-up done.". Already done → validation error "There is no open follow-up…" (**not displayed**, see risks) |

## 6. Today (landing): `GET /` (`home`)

**Server:** `auth`, `verified` only. Each section exists only for its capability (`TodayController.php:52-165`). At most 10 rows per section; the title shows the full count.

| Section | Capability (server) | Visible to | Rows / actions |
|---|---|---|---|
| Greeting "Good morning/afternoon/evening, <first name>" + long date | – | all | hour taken from the **browser** clock (`today/Index.vue:81-89`). Date from the server |
| "Nothing waiting for you today." | every section count = 0 (`:122`) | – | – |
| Follow-ups (N) + See all → /follow-ups | notes.manage | all | **own** follow-ups due ≤ today. Date red if overdue. "Done" → complete (`:184`) |
| Renewals to contact + See all → /renewals?contact=1 | billing.view | O, F, AM | RenewalActions. Decline only if `canDecline` (contract changeStatus) (`RenewalActions.vue:76,86`). Server: contract view (+changeStatus for decline) (`RenewalController.php:133-136,109`) |
| Deadlines + See all → /deadlines?tab=overdue | services.view | all | DeadlineItem. Handle/Dismiss only if `canManage` = services.manage (`DeadlineItem.vue:105`) |
| Monitors + See all → /monitors | services.view | all | down first. Links to service monitors tab |
| Mismatches | services.view | all | **no "See all" link** (`:329`) |
| Overdue dues + See all → /dues?tab=overdue | billing.view | O, F, AM | money in, visibleTo(actor), due before today |
| Could be suspended + See all → /services/non-payment | billing.view | O, F, AM | "Suspend…" only if `canSuspend` = services.manage, i.e. **owner** only in practice (`:446`) |
| Secrets to change | vault.use | O + flagged | **no "See all"** (`:462`). Links to the credential tab |
| Credentials of ended services | vault.use | O + flagged | **no "See all"** (`:499`) |

## 7. Work (employee kiosk): `GET /work`, `POST /work/{enter,leave,check-in,check-out,break,back}`, `POST /work/sessions/{id}/{report,correct,fix}`

**Server:** **no login.** These routes sit outside the auth group (`routes/web.php:76-87`). Access comes from a personal code stored in the session for 14 h, plus a fingerprint, so a replaced code ends the session (`WorkController.php:43-58,305-330`). An inactive employee, a removed code or expiry sends the user back to Enter. Session actions check the session belongs to the employee, else "session not found" (`:400-406`). Action errors return as error toasts (`:288-302`). An expired session redirects to /work with an error toast.

**work/Enter.vue**

| Element | Rule |
|---|---|
| Code field | type password, numeric, maxlength 12. "Continue" enabled only at exactly 4 or 6 digits (new codes are 4, old 6-digit ones still work), disabled while processing (`Enter.vue`). Server: code **required** ≤20 (`WorkController.php` enter) |
| Rate limits | wrong codes: 5/min/IP, 20/h/IP → "too many attempts"; 30/h or 100/day for all IPs → "Code entry is paused… Ask the owner to resume it." (`CodeEntryLimits.php`, `GuessLimiter.php`). Right codes and refused tries never count. When a site-wide limit is reached, owners get a "Check-in paused" notification and can **Resume check-in** on the presence page |

**work/Dashboard.vue**

| Element | Shown when | Does |
|---|---|---|
| "Leave" | always (`Dashboard.vue:250`) | `POST /work/leave` (no confirmation) |
| "Since check-in" clock | state ≠ offline (`:268`) | – |
| "Check in" | state = offline (`:296-300`) | `POST /work/check-in` |
| "Back" | state = away (`:306-310`) | `POST /work/back` |
| "Break" + reason form | state = working (`:314-345`) | reason **required** ≤500 → `POST /work/break` |
| "Check out" / "Stopped earlier?" | state ≠ offline (`:404-420`) | well after the planned end (askStopTimeAfter) it first asks when they stopped (`:156-185`). `ended_at` HH:MM ≤5 chars |
| Report card | `reportPrompt` (session ended within the window with no report) (`:426`) | report **required** ≤2000, blockers ≤2000 |
| Correction card | `correction` (auto-closed session needing review, no pending/approved request) (`:470`) | ended_at **required** HH:MM, note ≤2000 |
| Recent sessions | always. Empty text if none (`:552`) | auto-closed / report / "fix pending" notes. "Fix times" if `canFix` (within FIX_WINDOW_DAYS, no pending fix) (`:586`). Fix form: started_at, ended_at **required** HH:MM, note **required** ≤2000. Text depends on `selfCorrectionEnabled` |

## 8. Vault access log: `GET /vault/access-log`

**Server:** `authorize('audit', Credential)` = vault.audit, **owner only** (`AccessLogController.php:22`). Others get 403. The sidebar item is hidden for them (`AppSidebar.vue:214-219`).

| Element | Shown when | Does |
|---|---|---|
| Filters Who / Client / Credential / What / From / To + Apply | always (`AccessLog.vue:123-211`) | `router.get` with filters. Clients list = clients that ever had a credential (incl. deleted). The credential list is narrowed to the **server-side** client filter, so it only refreshes after Apply. Dates must be `YYYY-MM-DD` or they're ignored. from > to isn't checked |
| Table: When, Who, What (badge + denial reason), Credential, Reason, IP | rows (`:213-268`) | badge colours: revealed=open, denied=failed, rotated/created=active, updated=draft, deleted=ended (`:82-89`) |
| Credential link | credential not removed (`:244-250`) | `/services/{id}?tab=credentials` or `/clients/{id}?tab=credentials` |
| "(removed)" | credential soft-deleted (`:251-255`) | plain text, no link |
| Empty state | 0 rows | "Nothing in the vault access log yet" (shown even when filters simply match nothing) |

## 9. Vault offboarding: `GET /vault/offboarding/{user}`

**Server:** vault.audit (owner) (`OffboardingController.php:18`). Unknown user id gives 404. No sidebar entry. You reach it from the bell notification "X lost vault access: N secrets to change" or from the email (`ReportVaultOffboarding.php:35-51`). It fires when someone loses vault access by deactivation or flag removal, and only if they knew at least one secret.

| Element | Shown when | Does |
|---|---|---|
| Description | `person.hasAccess` (active and vault.use) → "still has vault access…", otherwise "no longer has vault access. Change each secret…" (`Offboarding.vue:73-80`) | – |
| "N of M left to change." / "All done…" | rows exist (`:82-88`) | – |
| Row: check/circle, label link (if not removed), kind, client, service, "Revealed N times, set by them, last <dt>", "Removed." / "Changed on <d>." | per credential known in the last 12 months (`:93-129`) | done = rotated by **someone else** after their last contact with it, or removed (`OffboardingReport.php:46-81`) |
| Empty state "Nothing to change" | no rows (`:133-138`) | – |

## 10. Global search (Ctrl/Cmd+K): `GET /search?q=` (JSON)

**Server:** clients.view (all) (`SearchController.php:23`). Needs `q` of at least 2 characters, otherwise empty. Up to 8 per group. Services only with services.view (all roles today) (`:64`).

| Element | Shown when | Does |
|---|---|---|
| Header "Search" button + Ctrl K hint | always (`GlobalSearch.vue:122-132`; mounted in `AppSidebarHeader.vue:29`) | Ctrl/Cmd+K toggles it from anywhere (`:92-97`) |
| Clients group | matches on name, code, legal_name. With ≥3 digits also phone **and NIF** (`SearchController.php:36-48`) | → `/clients/{id}` |
| Services group | name, reference, hostname (normalised), identifier. Live first (`:99-117`) | → `/services/{id}` |
| People group | contact name, **email**, phone (≥3 digits). Former contacts struck through (`GlobalSearch.vue:247-253`) | → `/clients/{cid}?tab=contacts` |
| "Nothing found." | q ≥2 and all groups empty (`:156-166`) | also flashes while the first request is in flight (no loading state) |
| Error line | 401 → "Your session has ended…", otherwise "Search is not available right now." (`:75-82`) | – |
| Keyboard | ↑/↓ through clients → services → people, Enter opens (`:99-112`) | – |

## 11. Notifications bell: `GET /notifications`, `POST /notifications/{uuid}/read`, `POST /notifications/read-all`

**Server:** any authenticated user (`routes/web.php:92-94`). Items limited to the types this user keeps in the bell **and** is allowed to receive (`NotificationPreferences.php:23-31`; type → capability `NotificationType.php:58-68`): Renewal/Suspension → billing.view; DueOverdue → billing.manage; Deadline*/Monitor/ServiceResume → services.view; FollowUp → clients.view; RotationDue → vault.use; VaultOffboarding → vault.audit. Last 30.

| Element | Shown when | Does |
|---|---|---|
| Red badge | `counts.notifications > 0` (shared prop). Shows "99+" above 99 (`NotificationBell.vue:95-99`) | – |
| Popover list | open → loads JSON (`:49-53`) | "Loading…" (first load only) / "The notifications could not be loaded." / "Nothing new." |
| Unread dot | `!item.read` | – |
| Item click | always | marks it read (errors ignored), then visits `url`, or reloads `counts` if there's no URL (`:59-72`) |
| "Mark all as read" | any loaded item unread (`:105-113`) | `POST /notifications/read-all`. Marks **all** unread, including muted types (`NotificationController.php:57`) |
| "Notification preferences" | always | `/settings/notifications` |

## 12. User menu / header

- **Header** (`AppSidebarHeader.vue`): sidebar toggle, breadcrumbs (when any), GlobalSearch, NotificationBell. Same for all roles.
- **User menu** (`NavUser.vue`, `UserMenuContent.vue`): name/avatar (+email in the dropdown), "Settings" → profile edit, "Log out" (POST logout, flushes Inertia cache). No role-dependent items.
- **AppHeader.vue / AppHeaderLayout.vue** are unused starter-kit leftovers, with "Repository"/"Documentation" links to the Laravel starter kit (`AppHeader.vue:58-72`). No layout imports AppHeaderLayout. Ignore them for QA, but they're dead code.

---

## 13. QA RISKS (ordered by importance)

| # | Risk | Where |
|---|---|---|
| R1 | **NIF lookup for users without clients.legal.** AM and T can't see NIFs, but both client searches match NIF digits. Typing a NIF fragment tells them which client has it. The list's "Company without NIF" filter is offered to everyone, while Data quality hides that count from non-legal users | `SearchController.php:43`, `ClientIndexQuery.php:124-127`, `clients/Index.vue:64,122` vs `DataQualityController.php:33` |
| R2 | **Credential URL is free text rendered as a live link.** No scheme check, so `javascript:`/`data:` are accepted. A value without a scheme ("cpanel.host.dz") becomes a broken relative link | `CredentialRequest.php` (`url` nullable string ≤500), `CredentialInput.php:36`, `CredentialsPanel.vue:187-195` |
| R3 | **Silent failures:** bare `router.post/delete` calls with no error UI, and the layout never renders `page.props.errors`. Completing an already-closed follow-up, "Left" on someone already left, or pinning a no-longer-visible event shows nothing | `Show.vue:213-234`, `today/Index.vue:99-101`, `followUps/Index.vue:30-36`, `ClientTimeline.vue:191-197`, no handler in `app.ts`/`AppSidebarLayout.vue` |
| R4 | **Destructive actions with no confirmation:** removing a warning (owner), removing a file, and "Done" on a follow-up (irreversible) | `Show.vue:386-394`, `Show.vue:996-1005`, `Show.vue:496-501`, `followUps/Index.vue:120-125` |
| R5 | **Endpoint with no UI:** `PATCH /notes/{id}` (author within 24 h or owner, can also flip `pinned`) has no UI. Pinned non-warning notes can't be unpinned or removed by anyone, owner included. Only warnings have a delete icon | `NotePolicy.php:12-20`, `routes/web.php:114`, `Show.vue:541-559` |
| R6 | **Hidden fields keep stale values:** changing source away from "referral" keeps `referred_by_client_id`, so the page shows "Came through: Website (<old referrer>)". Switching a company to individual keeps legal_name and NIF/NIS/RC/AI/RIB hidden but still submitted | `ClientFormDialog.vue:124-131,361,210,420`, `Show.vue:605-617` |
| R7 | **Editing a client or contact with a stored non-mobile phone fails.** The form pre-fills the raw value (`phoneDisplay` falls back to raw), so saving any other field gives "Enter a valid Algerian mobile number". Landlines can never be entered. Import also *requires* a phone, while the manual form doesn't | `ClientShowData.php:84`, `ClientFormDialog.vue:81`, `ContactDialog.vue:53`, `Phone.php:45`, `ParseClientCsv.php:43,88` vs `ClientRequest.php:34-38` |
| R8 | **Work kiosk loses typed text on server errors.** Break, report and correction forms reset and close in `onSuccess`, which also fires when the server answers with a flash error (303 back). Only the Fix form checks `failed()` | `work/Dashboard.vue:115-121,131-136,147-152` vs `:218-226`; `WorkController.php:299` |
| R9 | **Global search race:** no request sequencing, so a slow earlier response can overwrite newer results. "Nothing found." shows while the first request is pending | `GlobalSearch.vue:57-84,156-166` (compare `ClientTimeline.vue:83-117`, which guards with `latestRequest`) |
| R10 | **Today truncation with no way out:** Mismatches, Secrets to change and Credentials of ended services show 10 of N with no "See all" | `today/Index.vue:329,462,499`, `TodayController.php:36` |
| R11 | **Browser date vs Algiers date:** the date pickers' `min`/`max` (follow-up ≥ today, past event ≤ today, client since ≤ today) and the Today greeting use the browser clock, while the server validates against Africa/Algiers. Near midnight or on a mistimed device the UI allows what the server rejects, or the reverse | `InteractionDialog.vue:195`, `PastEventDialog.vue:14,72`, `ClientFormDialog.vue:57`, `today/Index.vue:81-89` |
| R12 | **Reveal audit noise (expected but verify):** opening Reveal fires the request at once, so without a fresh password every reveal first logs a "Denied – password" row. Users without 2FA log a denial on every click | `RevealDialog.vue:83-87`, `RevealCredential.php:38-50` |
| R13 | "Mark all as read" also clears muted notification types, which the bell never showed | `NotificationController.php:57` vs `:27,33` |
| R14 | Access log: Apply drops `per_page` (back to 10). from > to isn't validated (empty result shows the misleading "Nothing in the vault access log yet"). The credential dropdown ignores an unapplied client choice | `AccessLog.vue:91-104,219`, `AccessLogController.php:44-45,87-88` |
| R15 | Data quality: the clear-phone race (number no longer shared) uses `abort_unless(...,422,msg)`, which shows an error page, not a toast. The page also loads every no-phone client only to print a count | `DataQualityController.php:136,31`, `DataQuality.vue:129` |
| R16 | Follow-ups: a non-owner's `?user=<id>` is silently ignored (shows their own list). Verify it doesn't leak; it doesn't per code, so treat it as a check | `ClientInteractionController.php:37-39` |
| R17 | Sidebar: "Follow-ups" and "Vault access log" appear under a stray "Platform" heading between Receivables and Services | `AppSidebar.vue:234-257`, `NavMain.vue:26` |
| R18 | Edit on a credential isn't disabled when the vault is unconfigured, while Add, Reveal and Change secret are. Harmless, since update needs no key, but inconsistent | `CredentialsPanel.vue:242-248` vs `:142,229,238,252` |
| R19 | Dead starter-kit header with external GitHub/docs links (unused). Remove it, or ignore it in automation | `components/AppHeader.vue:58-72`, `layouts/app/AppHeaderLayout.vue` |

**Checked and consistent (no mismatch found):**
- Every client-page button that needs clients.manage is gated by `client.abilities.update`/`file.canDelete`, and the server uses the same policy.
- Billing tab, statement, money columns, legal identifiers: the server nulls the data, so there's no client-only hiding.
- Timeline pin/redact: owner only on both sides.
- Import, Data quality and the Vault pages 403 server-side and match the hidden buttons.
- Credentials: the list is never sent without vault.use, and reveal is fully re-checked server-side.
