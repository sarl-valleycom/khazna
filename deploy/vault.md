# Credentials vault: keys, rotation, restore, break-glass

Khazna keeps client access details (control panels, admin panels, SFTP, transfer codes) as
AES-256-GCM ciphertext made with `VAULT_KEY`. The key lives only in `.env` on the server and
in the owner's offline copies. **Without the key the secrets cannot be recovered. That is the
point.** Read `doc/phases/08-credentials-vault.md` section 08.6 for what goes into the vault
and what stays in the password manager.

## 1. First setup (VLT-01)

1. On the server, in the app directory:

   ```bash
   php artisan vault:key
   ```

   It prints a new random key (32 bytes, base64) and writes nothing.

2. Put it in `.env`:

   ```dotenv
   VAULT_KEY=<the printed key>
   VAULT_KEY_VERSION=1
   VAULT_PREVIOUS_KEYS=
   ```

   Then `php artisan config:cache` if the config is cached.

3. **Before storing any credential**, the owner makes the offline copies (section 4) and
   confirms them. Tick "VAULT_KEY generated on the server and its offline copy confirmed by
   the owner" in the phase exit checklist.

4. Check: `php artisan vault:verify` prints `Decrypted: 0. Failed: 0.` (nothing stored yet).

Without `VAULT_KEY`, the Credentials tabs say "vault not configured" and the rest of Khazna
works normally.

## 2. Who gets access

- The owner has it by role. Everyone else needs **Vault access** ticked in Users (owner only).
- Revealing a secret needs two-factor authentication on the account and the password
  confirmed in the last 15 minutes. The Users list shows "No 2FA" for anyone with vault
  access who has not set it up yet.
- Taking vault access away, or deactivating the person, emails the owner the list of
  secrets they revealed, added or changed in the last 12 months
  (`/vault/offboarding/<user id>`): change each one at the provider, then use **Change
  secret** in Khazna. Only a change made by someone else ticks a line off.
- Every reveal and every refusal is in **Vault access log** (owner).

## 3. Rotating the key (VLT-03)

Rotate when the key may have been exposed (someone with server access left, the server or a
backup with `.env` was compromised), and otherwise once a year.

1. Generate the new key: `php artisan vault:key`.
2. Edit `.env`: move the current key to the previous list with its version, and set the new
   one with the next version. From version 1 to 2:

   ```dotenv
   VAULT_KEY=<new key>
   VAULT_KEY_VERSION=2
   VAULT_PREVIOUS_KEYS="1:<old key>"
   ```

   `php artisan config:cache` if the config is cached. Khazna reads old rows with the old
   key and writes new ones with the new key, so nothing stops working in between.

3. Re-encrypt every row:

   ```bash
   php artisan vault:rotate-key
   ```

   One row per transaction, removed credentials included, with a progress bar. If it stops
   (deploy, timeout), run it again: it continues with the rows still on old versions. It
   ends with `Rows still on old versions: N.`

4. **Only when it reports `0`**: remove the old key from `VAULT_PREVIOUS_KEYS`, update the
   offline copies (section 4), then run `php artisan vault:verify`: `Failed: 0.`
5. Keep the old key's offline copy until the next monthly restore test passes (section 5):
   older backups were made with it.

## 4. Offline copies (break-glass, VLT-04)

The owner keeps two copies of the current `VAULT_KEY` (and of its version number) outside
the server:

- in their **personal** password manager (not the company's shared vault), as a secure note
  "Khazna VAULT_KEY v<version>";
- **on paper in a safe**, written clearly (base64 is case-sensitive: `O` and `0`, `l` and `1`
  matter).

Never put the key in the backup archive, in a chat, in an email or in the repository. The
database backups hold only ciphertext; a backup is useless without the key and the key is
useless without the backup.

**If the server is lost:** rebuild it, restore the latest backup (section 5), then type the
key from the offline copy into `.env` with the same `VAULT_KEY_VERSION`. Run
`php artisan vault:verify`.

**If the key is lost and no copy exists:** the secrets are gone. Credentials keep their
labels, URLs and usernames; reset each password at the provider and use **Change secret**.

## 5. Monthly restore test (FIX-02)

Once a month, with the backup restore test, also prove the vault decrypts:

1. Restore the latest dump into a scratch database (never the live one), e.g.
   `khazna_restore`.
2. Add a connection for it to the server's `config/database.php` or run the check from a
   copy of the app whose `.env` points `DB_DATABASE` at the scratch database; in both cases
   with the **same `VAULT_KEY`**.
3. Run:

   ```bash
   php artisan vault:verify --connection=<scratch connection>
   ```

   It decrypts every stored secret, prints `Decrypted: N. Failed: 0.` and the count per key
   version, and never prints a value. Any failure lists the row ids.
4. Note the date and the result below, then drop the scratch database.

| Date | Backup of | vault:verify | By |
|---|---|---|---|
| | | | |

## 6. Honest limit

On shared hosting, whoever takes over the server gets both the database and `.env`, so both
the ciphertext and the key. That is why the accounts that would affect many clients at once
stay in the dedicated password manager (08.6), and why a VPS is worth considering once the
vault holds many clients' access.
