# ADR-0153: Malware scanning, payroll bank approval, per-workspace keys and locked backups

- **Status:** Accepted
- **Date:** 2026-12-27
- **Sprint:** 54C
- **Source:** findings 7, 8, 11 and 12 of the [security review](../security/security-review-2026-12.md).

## Context

Four gaps from the review:

- **No malware scanning.** The threat model (T11) promises it. Files were checked by type and size only, so a booby-trapped PDF a client sent could reach a bookkeeper's laptop through us.
- **Payroll bank changes took effect straight away.** The most common payroll fraud is a fake "please change my bank details" email, or an insider quietly redirecting one salary. One person could make the change and the next pay run would send the money.
- **One APP_KEY encrypted every secret.** Mailbox and bank-feed tokens, tax and ID numbers and bank accounts were all encrypted with the app key, so anyone with a database copy and that one key could read every customer's. The threat model (T6) promises per-group keys.
- **Backups could be deleted with the same credentials** that write them, and every copy was with one provider. Ransomware or a stolen key could remove them all.

## Decision

1. **Every file is checked for malware** with ClamAV (`clamd`, in the cluster, no outside access but signature updates).
   - **Uploads:** middleware on every API route streams each uploaded file to clamd before any code sees it. Infected: refused with `file-infected` and logged. Scanner unreachable: refused with `scanner-unavailable` and `Retry-After`, never let through unchecked.
   - **Incoming email and WhatsApp files** can't be refused once they've arrived. Infected files are never stored; the email shows the file was removed. Files that couldn't be checked are kept but can't be opened (`file-being-checked`) until a check passes; a queued job tries again every 10 minutes for a day.
   - Like Microsoft's Dynamic Delivery, the message is readable straight away and only the file waits.
2. **A change to where someone is paid needs a second person.**
   - Changing an employee's account number, bank, branch or account type keeps the old details for pay and stores the new ones, encrypted, as waiting.
   - The other payroll people get an email to check it by phone on the number they already have; the employee is told their details are being changed, so a change they didn't ask for is spotted.
   - Someone other than the person who made it approves or declines it (with "Confirm it's you"). If nobody else in the company manages payroll, the person who made it can approve it themselves after 24 hours, once the employee has had the notice.
   - Supplier bank changes already need someone else to phone the supplier (Sprint 23D).
3. **Each workspace has its own encryption key** (envelope encryption).
   - A random 256-bit data key per workspace, stored in `tenant_keys` only wrapped with AES-256-GCM under `UWH_DATA_KEK`, a key-encryption key kept outside the database and apart from `APP_KEY`. The wrapping is bound to the workspace and key version.
   - The `TenantEncrypted` cast encrypts values with AES-256-GCM using the workspace's key, with the workspace id as additional data, so a value copied into another workspace's row won't open.
   - Used for payroll tax, ID and bank details, waiting bank changes, supplier bank accounts, and every connection's credentials and tokens (mailboxes, calendars, drives, integrations, accounting sync, bank feeds, single sign-on).
   - Values written before still read (APP_KEY) and move over on the next save or with `security:reencrypt`. `security:reencrypt --rotate` makes a new key version and moves everything onto it. Runbook: [encryption keys](../operations/encryption-keys.md).
4. **A locked copy of every backup with a second provider.**
   - Terraform module `offsite-backup`: an AWS S3 bucket in Cape Town (South Africa) with **Object Lock in compliance mode** for 35 days, versioning, encryption, public access blocked and HTTPS only.
   - The nightly job writes the same `age`-encrypted dump there with a key that can **only add** objects: it can't list, read, overwrite or delete. Nobody, us included, can delete a copy before it expires.
   - The job fails loudly if the locked copy isn't configured.

## Alternatives considered

- **A commercial scanning API.** Better detection of new threats, but it sends customers' files to another company. ClamAV runs inside our cluster; we can add a sandbox later for enterprise cells.
- **Scan in the background and quarantine uploads.** Kinder to slow uploads, but every module would need to know about a file that isn't ready. Scanning on upload is simple and fast for business-sized files.
- **A cloud key management service now.** The right long-term home for `UWH_DATA_KEK` (and customer-held keys for enterprise cells). The wrapping format leaves room for it without re-encrypting data.
- **Write-only keys on our main provider.** DigitalOcean Spaces keys can't be limited to adding objects, and a second provider also protects against losing the first.

## Consequences

- Upload latency grows by the scan time (well under a second for typical files). When ClamAV is down, uploads wait; incoming email is never lost.
- Payroll staff approve bank changes; sole payroll people wait a day.
- `UWH_DATA_KEK` must be backed up as carefully as the database: without it, encrypted values can't be read. It's held in the secret store and in HQ's offline key safe, never in the database or its backups.
- The test suite runs without a KEK (legacy behaviour) and without a scanner; their own tests switch them on.
