# ADR-0149: Deleting cancelled workspaces after 90 days

- **Status:** Accepted
- **Date:** 2026-12-26
- **Sprint:** 53I
- **Closes:** the open finding in the [Sprint 31D POPIA review](../security/popia.md#sprint-31d-popia-review): a group's data must be deleted automatically 90 days after it cancels.
- **Builds on:**
  - ADR-0076: billing
  - ADR-0085: POPIA rights
  - ADR-0134: moving a workspace between cells, whose clean-out this reuses

## Context

POPIA (section 14) says personal information may not be kept longer than needed. Our retention table promised "life of subscription + 90 days", but nothing deleted a cancelled workspace, so its data stayed until someone deleted it by hand. Muzi asked for HQ to have a switch: on by default, and when it's off, nothing is deleted.

## Decision

1. **When a workspace counts as cancelled.** Its package status is `cancelled`.
   - A paid package that ends and lands on the free package isn't cancelled; that workspace is still in use.
   - The day it became cancelled is stored (`hq_subscriptions.cancelled_on`). Coming back to any other status clears it and any emails sent.
   - Workspaces already cancelled when this shipped count from the release day, so nobody is deleted without the full notice.
2. **The dates.**
   - **First email:** on day 60, to the billing contact.
   - **Last reminder:** 7 days before the date.
   - **The date:** day 90, but never sooner than 30 days after the first email. Switching back on after a long time off therefore always starts with an email and a full 30 days.
   - **Both emails:** give the date and say it can't be undone. They say how to keep the workspace (choose a package) and how to take copies first.
3. **One switch in HQ** (HQ → Cancelled workspaces; owner and admin, `platform.manage`).
   - It is stored as `retention.delete_cancelled` and is on unless someone turns it off.
   - **Off:** the nightly run emails nobody and deletes nothing. The page warns that data is then kept with no end date, which needs a reason that could be explained to the Information Regulator, such as a legal hold.
   - Every change is in the HQ audit log.
4. **The nightly run** (`hq:delete-cancelled-data`, 03:10 South African time, on one server).
   - **The cell goes first:** a signed `POST /internal/v1/groups/{group}/erase` with the group id repeated as confirmation. The cell refuses unless that group's package is cancelled, so a mistaken call can't delete a paying customer.
   - **What the cell deletes:**
     - every row, using the same clean-out as a workspace move;
     - the people who belong to no other workspace there, with their sign-in records;
     - the group's files on every file disk.
   - **Then the control plane:**
     - removes the workspace's addresses, edge routes, custom domains and workspace-finder entries;
     - marks the directory row `deleted`, renaming it so the address is free again.
   - **Then HQ:**
     - removes card and debit-order tokens, feedback copies and check-in notes;
     - records the deletion in the audit log.
   - **If anything fails,** nothing more changes and it tries again the next night.
5. **What stays.**
   - Invoices and the billing name, VAT number and address, for 5 years, because tax law asks for them.
   - The directory row, marked deleted, because invoices point at it.
   - Encrypted backups still hold the data until they age out after 35 days.
6. **A deleted workspace can't be changed in HQ.** Changing its package or pausing it is refused. The business can sign up again.

## Consequences

- The retention promise in the POPIA documents is now true and automatic.
- **Records the customer must keep themselves.** Staff records that a customer must keep for 3 years as an employer (BCEA) are the customer's to take before the date. The emails say so in plain words: take copies first.
- **Not built:** a hold for one customer while the switch stays on for everyone else. If it's needed, add a per-customer "keep for now" with a reason and an end date.
