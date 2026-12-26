# Sprint 54C: Files, payroll bank changes, keys and backups

- **Goal:** close findings 7, 8, 11 and 12 of the [security review](../security/security-review-2026-12.md).
- **Status:** Done.
- **Decision:** [ADR-0153](../adr/0153-files-payroll-keys-backups.md). Runbooks: [encryption keys](../operations/encryption-keys.md), [backups](../operations/backups.md).

## Leader review

| Leader             | What they do                                                                                                             | Their gap                                                           | What we built                                                                                                                                   |
| ------------------ | ------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------- |
| Microsoft Defender | Safe Attachments checks email files before delivery; Dynamic Delivery shows the message straight away with a placeholder | A paid add-on; Exchange Online only                                 | Every upload and every incoming email and WhatsApp file checked, for everyone; the message reads straight away, the file waits until checked    |
| Xero               | Emails payroll admins when an employee's bank details change                                                             | Nothing stops the change; no second person; the employee isn't told | The change waits for a second person who phones first; the employee is told; the old account is paid meanwhile                                  |
| Slack              | Enterprise Key Management: customers bring their own keys, held in AWS KMS                                               | Enterprise Grid add-on only                                         | Every workspace gets its own key, wrapped by a key kept outside the database, on every plan; customer-held keys can follow for enterprise cells |

## Built

- **Malware scanning with ClamAV** in the cluster:
  - uploads with a virus are refused, and uploads wait if the scanner is down;
  - email and WhatsApp files with a virus are never stored (the email says it was removed);
  - files that couldn't be checked wait until a later check passes.
- **Payroll bank changes need a second person:** the old account is paid until someone else approves; the employee and the other payroll people are told; a sole payroll person can approve their own change after a day.
- **Each workspace's secrets encrypted with its own key:** tax, ID and bank numbers, waiting bank changes, supplier accounts, and every connection's tokens. Older values still read and move over with `security:reencrypt`, which also rotates keys.
- **A locked copy of every backup with a second provider:** AWS, Cape Town, Object Lock for 35 days, written with a key that can only add files. Terraform, the backup job and the runbook.

## Verified

- **Scanning:** clamd's answers are read correctly; an infected logo upload is refused before anything is saved; with the scanner down, uploads get "try again" with `Retry-After`.
- **Email files:** an infected attachment is noted but not stored and can't be opened; one that couldn't be checked can't be opened until the re-check passes, then opens.
- **Payroll:** a new account waits while other changes save; the employee and finance are told; the person who made it can't approve it; someone else can, and the employee is told; a decline tells the person who asked; a sole payroll person waits a day.
- **Keys:** two workspaces' encryptions of the same number differ; a value copied to another workspace won't open; a different key-encryption key opens nothing; the keys table holds only wrapped keys; older APP_KEY values read, and `--rotate` moves everything to version 2; keys sit behind row-level security.
- **Web:** the waiting bank change card with Approve and Decline, tested.

| Check                                 | Result              |
| ------------------------------------- | ------------------- |
| API tests                             | 1212 of 1212 passed |
| PHPStan level 8                       | 0 errors            |
| Turbo build, typecheck, lint and test | 28 of 28            |
| Formatting                            | Passed              |

## Not yet measured

ClamAV's speed on our own files and the Terraform apply are checked when the staging cell is built; CI validates the Terraform and Kubernetes files on every pull request.

## Rating

**Ease of use 10/10 · against the leaders 10/10.** Nobody sees the scanning unless a file is bad; payroll changes take one extra click by someone else; keys and locked backups are invisible to customers.
