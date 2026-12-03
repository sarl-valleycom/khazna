# Phase 08: Credentials vault

| | |
|---|---|
| Effort | 1 to 2 weeks |
| Depends on | 06 (credentials attach to clients and services), 05 (capabilities) |
| Outcome | Client access details (control panels, admin panels, SFTP, store consoles we manage for a client) live in Khazna, encrypted, revealed one at a time, with every access logged. Nobody sends passwords over WhatsApp any more |
| Requirement IDs | VLT-01..20 |

This is the most security-sensitive part of Khazna. Read section 08.6 before building anything: it decides what goes into the vault and what does not.

---

## 08.1 Keys

- [x] **VLT-01** `VAULT_KEY` (32 random bytes, base64) and `VAULT_KEY_VERSION` in `.env`, separate from `APP_KEY`. `VAULT_PREVIOUS_KEYS` holds older versions during a rotation. If the key is missing, vault pages show "vault not configured" and the rest of the app works normally.
- [x] **VLT-02** `VaultCipher`: AES-256-GCM through a Laravel `Encrypter` built with the vault key. The encrypted plaintext is `{"id": <credential id>, "v": <secret>}`; decryption checks that the id matches the row, so a ciphertext copied onto another row fails. `key_version` is stored on each row.
- [x] **VLT-03** `vault:rotate-key`: re-encrypts every credential with the current key, one row per transaction, resumable, with a progress count. The old key is removed from `.env` only after the command reports zero rows on old versions.
- [x] **VLT-04** Break-glass: the owner keeps an offline copy of `VAULT_KEY` (in their personal password manager and on paper in a safe). Without the key, the secrets cannot be recovered; that is the point. The monthly backup restore test (FIX-02) also decrypts one test credential. Write the procedure in `deploy/`.

Notes (08.1):
- The procedure is `deploy/vault.md`: first setup, who gets access, key rotation, offline copies, the monthly restore check and the honest limit.
- `php artisan vault:key` prints a new key and writes nothing. `VAULT_PREVIOUS_KEYS` is `"1:<base64>,2:<base64>"`. A key that is not 32 bytes of base64 counts as missing.
- `vault:rotate-key` re-encrypts removed credentials too, so the old key can go. It ends with "Rows still on old versions: N" and fails while N > 0; a row it cannot read is listed by id, never by value.
- VLT-04 deviation: the restore check decrypts **every** stored secret (`php artisan vault:verify --connection=<scratch>`), not one test credential, and prints only counts and row ids.

## 08.2 Credentials

- [x] **VLT-05** `credentials` table and a Credentials tab on the client and service pages. The list shows label, kind, URL, username, owner (ours or the client's), sensitivity and last rotation. **Never the secret.**
- [x] **VLT-06** The secret field is write-only. Editing a credential never prefills it. "Change secret" is its own action: it sets `rotated_at` and writes `credential.rotated`.
- [x] **VLT-07** On the model, `secret_ciphertext` is hidden from serialization and excluded from the audit log. The credential Data class has no secret property at all.
- [x] **VLT-08** Password generator in the form (browser `crypto.getRandomValues`, 20 characters by default).

Notes (08.2):
- The Credentials tab is on both pages. On the client page a credential can belong to the client as a whole or to one of its services; on a service page, to that service. The tab label counts them for everyone; someone without vault access sees "N credentials (no access)" and nothing else.
- The row is inserted, then its secret sealed against the new id, in one transaction: the ciphertext column is nullable only for that instant.
- `credential.added`, `credential.rotated` and `credential.removed` are technical events with the vault audience, which is now `vault.use` (it was owner-only). Editing a credential's details is not a timeline event; the audit log keeps the old values, without the ciphertext.
- A secret typed into a form that fails validation is never flashed back into the session (`dontFlash('secret')`).
- The generator leaves out look-alike characters (l, I, O, 0, 1) and always has a lowercase letter, a capital, a digit and a symbol. Multi-line kinds (SSH key, recovery codes, certificate, secure note) get a text area instead.

## 08.3 Revealing a secret

- [x] **VLT-09** `POST /credentials/{id}/reveal` returns `{ "value": ... }` with `Cache-Control: no-store`. Required, in this order:
  1. `vault.use` (the user's `vault_access` flag, or owner);
  2. two-factor authentication enabled on the account (otherwise a link to set it up);
  3. password confirmed in the last 15 minutes (Laravel's `password.confirm`, 900 s);
  4. a reason, for `high` sensitivity credentials;
  5. under 30 reveals in the last hour for this user (rate limit).
- [x] **VLT-10** Every reveal and every refused attempt writes a `credential_access_logs` row (user, action, reason, IP, user agent). Reveals are not timeline events.
- [x] **VLT-11** The interface shows the value for 30 seconds, offers a copy button, then clears it from component state. Secrets are never in Inertia props, so they are never in the page's history state either.
- [x] **VLT-12** Access log screen (`vault.audit`): filter by user, credential, client and date.

Notes (08.3):
- A refusal answers with a code the interface acts on: `two_factor` (403, with a link to `/settings/security`), `password` (423: the reveal dialog asks for the password through Fortify's `/user/confirm-password`, then retries), `reason` (422), `rate_limit` (429), `no_access` (403), `not_configured` (503) and `error` (500). Each writes a `denied` row with that reason in `credential_access_logs.denial`.
- The password check uses Laravel's own `auth.password_confirmed_at`, with the vault's 15 minutes instead of the app's 3 hours.
- The hourly limit counts `revealed` rows in the access log, under a lock on the person's row, so two tabs cannot race past 30.
- Created, edited, secret changed and removed are logged too, so the log answers "who touched this credential".
- The access log is at `/vault/access-log`, linked in the sidebar for `vault.audit` (the owner). It also filters by action.

## 08.4 Lifecycle

- [x] **VLT-13** Rotation: `rotate_every_days` (default empty; 180 suggested for `high`). Rotations that are due appear on the Today page and in the digest (`vault:rotation-due`).
- [x] **VLT-14** Offboarding: when a user is deactivated or loses vault access, the owner receives a report of every credential that user revealed in the last 12 months, as a rotation checklist.
- [x] **VLT-15** When a service ends, Khazna asks what to do with its credentials: hand over to the client (VLT-16) or remove (soft delete, `credential.removed`).
- [x] **VLT-16** Handover: when a client leaves or takes a service in-house, the owner reveals each credential with the reason "handover" and sends it through a channel agreed with the client. There is no bulk export of secrets, ever.

Notes (08.4):
- Rotation: a credential is due on the Algiers day `rotate_every_days` after its last change of secret (or its creation). `vault:rotation-due` runs at 02:15 and notifies people with `vault.use`, once per credential and due date; the Today page has a "Secrets to change" section. Choosing high sensitivity suggests 180 days.
- Offboarding: losing vault access means being deactivated, losing the flag, or leaving the owner role without the flag. The report goes to people with `vault.audit` by email and in the bell, and the checklist is `/vault/offboarding/<user id>`: it lists the secrets they revealed **and the ones they typed in themselves** (added or changed). A line is done once **someone else** changed the secret after the last time the person saw or set it, or the credential was removed; a change they made themselves does not count, since they know the new value. Nothing is sent when there is no such secret. A mail server that fails is reported and does not undo the change to the user; the bell still has the checklist.
- Ending a service asks, to someone with vault access, whether to keep its credentials for the handover or remove them now. Kept ones are listed on the Today page ("Credentials of ended services") and the service's Credentials tab offers **Hand over** (a reveal with the reason "handover") then **Remove**, marked as handed over. A service ended by someone without vault access, or by the nightly job, keeps its credentials.
- A client is not deleted while the vault still holds its credentials (hand them over or remove them first), and a credential whose client is deleted is not revealed (`no_access`).

## 08.5 Safety tests

- [x] **VLT-17** With a known test secret: it does not appear in the `credentials` table in plain text, nor in `activity_log`, `client_events`, `notifications`, the application log, the props of the client, service and credential pages, or any Excel or PDF export.
- [x] **VLT-18** A ciphertext copied onto another credential row fails to decrypt.
- [x] **VLT-19** Without 2FA: refused with a link to set it up. Without a recent password confirmation: asked to confirm. The 31st reveal in an hour: 429.
- [x] **VLT-20** An exception during a reveal is reported without the decrypted value or the request body.

Notes (08.5):
- Tests: `tests/Feature/Phase8/VaultTest.php` (the 7 scenarios), `VaultSafetyTest.php` (VLT-17 to VLT-20, an empty key, the append-only log) and `VaultLifecycleTest.php` (rotation, end of service, handover, the access log, offboarding by flag).
- VLT-17 is checked against every table of the database and every log message written during the test, not only the tables listed.
- VLT-20: a failure after the checks is reported as `RevealFailed`, which names the credential and the exception class only and is never chained to the original. Secrets pass through the cipher as `#[SensitiveParameter]`, so a stack trace does not show them either.

## 08.6 What goes in the vault (policy)

| Goes in the Khazna vault | Stays in a dedicated password manager, linked from Khazna |
|---|---|
| Per-client control panel logins (cPanel, Plesk) | The registrar master account |
| Website and app admin panels we manage for a client | Our Apple Developer and Google Play Console owner accounts |
| SFTP and SSH accounts on client sites | Hosting reseller or server root accounts |
| A client's DNS or registrar account when the client owns it | The company's email admin and DNS provider master accounts |
| Domain transfer (auth) codes, kept until used | Bank and payment accounts |
| API keys of third-party services for one client's app | Any account whose loss would affect many clients at once |

For the right-hand column, Khazna stores a `secure_note` credential that says **where** the account is ("Password manager › Infra › Registrar"), never the password.

We store **admin** access only. We do not keep the passwords of a client's individual mailboxes or end users: when needed, we reset them.

Honest limit: on shared hosting, whoever takes over the server gets both the database and the vault key. That is why the right-hand column exists, and why moving to a VPS is worth considering once the vault holds many clients' access.

---

## Acceptance scenarios

1. The owner (with 2FA) creates a credential. The database holds only ciphertext; the audit log row has no secret.
2. A technician with vault access but no 2FA is sent to set it up; after that, asked for the password; then sees the value for 30 seconds. One access-log row exists.
3. A user without vault access sees "3 credentials (no access)" on the service page and nothing else.
4. The 31st reveal within an hour is refused with 429 and logged as `denied`.
5. Deactivating a user who revealed 5 credentials sends the owner a report listing those 5.
6. After `vault:rotate-key`, every credential decrypts with the new key, and a backup restored into a scratch database decrypts the test credential.
7. The client page, the timeline, the digest and every export contain no secret (VLT-17).

## Exit checklist

- [ ] `VAULT_KEY` generated on the server and its offline copy confirmed by the owner.
- [ ] Everyone with vault access has 2FA enabled.
- [ ] Credentials of the five largest clients moved in; the old copies (WhatsApp messages, spreadsheets) deleted.
- [ ] The crown-jewel accounts are in the password manager, each with a `secure_note` pointer in Khazna.

## Open questions

| # | Question | Default |
|---|---|---|
| 1 | Built-in vault or only an external password manager? | Both, split as in 08.6 (README decision 3) |
| 2 | Who gets vault access? | The owner and named technicians |
| 3 | Which password manager for the crown jewels? | Bitwarden (organization plan) with hardware-key 2FA for the owner |
