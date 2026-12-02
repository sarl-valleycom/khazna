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

- [ ] **VLT-01** `VAULT_KEY` (32 random bytes, base64) and `VAULT_KEY_VERSION` in `.env`, separate from `APP_KEY`. `VAULT_PREVIOUS_KEYS` holds older versions during a rotation. If the key is missing, vault pages show "vault not configured" and the rest of the app works normally.
- [ ] **VLT-02** `VaultCipher`: AES-256-GCM through a Laravel `Encrypter` built with the vault key. The encrypted plaintext is `{"id": <credential id>, "v": <secret>}`; decryption checks that the id matches the row, so a ciphertext copied onto another row fails. `key_version` is stored on each row.
- [ ] **VLT-03** `vault:rotate-key`: re-encrypts every credential with the current key, one row per transaction, resumable, with a progress count. The old key is removed from `.env` only after the command reports zero rows on old versions.
- [ ] **VLT-04** Break-glass: the owner keeps an offline copy of `VAULT_KEY` (in their personal password manager and on paper in a safe). Without the key, the secrets cannot be recovered; that is the point. The monthly backup restore test (FIX-02) also decrypts one test credential. Write the procedure in `deploy/`.

## 08.2 Credentials

- [ ] **VLT-05** `credentials` table and a Credentials tab on the client and service pages. The list shows label, kind, URL, username, owner (ours or the client's), sensitivity and last rotation. **Never the secret.**
- [ ] **VLT-06** The secret field is write-only. Editing a credential never prefills it. "Change secret" is its own action: it sets `rotated_at` and writes `credential.rotated`.
- [ ] **VLT-07** On the model, `secret_ciphertext` is hidden from serialization and excluded from the audit log. The credential Data class has no secret property at all.
- [ ] **VLT-08** Password generator in the form (browser `crypto.getRandomValues`, 20 characters by default).

## 08.3 Revealing a secret

- [ ] **VLT-09** `POST /credentials/{id}/reveal` returns `{ "value": ... }` with `Cache-Control: no-store`. Required, in this order:
  1. `vault.use` (the user's `vault_access` flag, or owner);
  2. two-factor authentication enabled on the account (otherwise a link to set it up);
  3. password confirmed in the last 15 minutes (Laravel's `password.confirm`, 900 s);
  4. a reason, for `high` sensitivity credentials;
  5. under 30 reveals in the last hour for this user (rate limit).
- [ ] **VLT-10** Every reveal and every refused attempt writes a `credential_access_logs` row (user, action, reason, IP, user agent). Reveals are not timeline events.
- [ ] **VLT-11** The interface shows the value for 30 seconds, offers a copy button, then clears it from component state. Secrets are never in Inertia props, so they are never in the page's history state either.
- [ ] **VLT-12** Access log screen (`vault.audit`): filter by user, credential, client and date.

## 08.4 Lifecycle

- [ ] **VLT-13** Rotation: `rotate_every_days` (default empty; 180 suggested for `high`). Rotations that are due appear on the Today page and in the digest (`vault:rotation-due`).
- [ ] **VLT-14** Offboarding: when a user is deactivated or loses vault access, the owner receives a report of every credential that user revealed in the last 12 months, as a rotation checklist.
- [ ] **VLT-15** When a service ends, Khazna asks what to do with its credentials: hand over to the client (VLT-16) or remove (soft delete, `credential.removed`).
- [ ] **VLT-16** Handover: when a client leaves or takes a service in-house, the owner reveals each credential with the reason "handover" and sends it through a channel agreed with the client. There is no bulk export of secrets, ever.

## 08.5 Safety tests

- [ ] **VLT-17** With a known test secret: it does not appear in the `credentials` table in plain text, nor in `activity_log`, `client_events`, `notifications`, the application log, the props of the client, service and credential pages, or any Excel or PDF export.
- [ ] **VLT-18** A ciphertext copied onto another credential row fails to decrypt.
- [ ] **VLT-19** Without 2FA: refused with a link to set it up. Without a recent password confirmation: asked to confirm. The 31st reveal in an hour: 429.
- [ ] **VLT-20** An exception during a reveal is reported without the decrypted value or the request body.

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
