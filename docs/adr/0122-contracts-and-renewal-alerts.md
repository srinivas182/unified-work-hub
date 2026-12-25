# ADR-0122: Contracts and renewal alerts

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 43B

## Context

Sprint 43's second module is a contracts register: leases, subscriptions, insurance and client agreements, with an alert before each renewal. The costly mistake is missing the **notice date** (the end date minus the notice period), not the end date. Leaders (ContractWorks, Juro, PandaDoc) sell this as a stand-alone repository, as a paid add-on, or behind a demo. Here the alert can be real work: a job for the owner, in the same place as the rest of their work.

The Client IT module (Sprint 28C, ADR-0073) already used `PATCH /api/v1/contracts/{id}` for IT support contracts.

## Decision

1. **A new optional module, Contracts** (`app/Modules/Contracts`, off by default).
   - **Tables:** `contracts`, `contract_events` (what happened), and `contracts_due`, a no-RLS table of ids and dates read by the morning run.
   - **Permissions:** `contracts.contract.view` (see the register) and `contracts.contract.manage` (add, change, renew, end, attach the signed copy).
2. **What a contract holds:** what it is; a client, supplier or other party; start and end dates (an empty end date means it runs until cancelled); notice in days; what happens at the end (renews on its own for N months, we decide each time, or a fixed term that ends); the value in minor units per month, year or once; an owner (the person adding it by default); a reference; notes; and one signed copy.
3. **The notice date** is the end date minus the notice period. The state comes from it:
   - **ok:** the notice date is further away than the alert lead time;
   - **decide:** the notice date is within the lead time;
   - **overdue:** the notice date has passed;
   - **open:** there's no end date;
   - **ending, ended:** "We won't renew" was chosen, or the contract has closed.
4. **Alerts:**
   - **When:** the owner chooses how early the first alert comes: 14, 30 (the default), 60 or 90 days before the notice date. Reminders follow a week before and on the day.
   - **The first alert** makes a system job, "Decide on renewal: …" (or "Contract ends: …"), for the owner through `Jobs::createJob`. It also sends a push and email to the owner and the company owners. Each alert is marked done against its notice date, so it goes once.
   - **Running it:** `contracts:due` runs every day at 06:40 SAST. It dispatches one unique job per group from `contracts_due`, so nobody runs anything by hand.
5. **On the end date:**
   - **Renews on its own:** the end date moves on by the renewal length, and the owner and company owners are told.
   - **Won't renew, or a fixed term:** the contract ends.
   - **Either way,** the open renewal job is closed through `Jobs::complete`.
6. **Renew** (`POST /contracts/{id}/renew`, optionally `until`) moves the end date on, closes the job and starts the next round of alerts. **We won't renew** (`POST /contracts/{id}/end`) lets it run to its end date, then close.
7. **The signed copy** is kept on the private disk under the group's folder. It is opened only through a signed link that lasts 30 minutes, and the file route checks the path belongs to the caller's group.
8. **The Client IT route moves.** Its support-contract update moves to `PATCH /support-contracts/{id}` (same route name), and `/contracts` belongs to this module. The public API isn't published until Sprint 45, and the web app was the only caller. It was changed in the same release.
9. **Audit:** `contracts.contract.added`, `.changed`, `.renewed`, `.ending` and `.file` are recorded.

## Consequences

- A missed notice date now becomes a job with an owner, not a calendar entry someone has to notice.
- The register shows what's running, what needs a decision in 90 days, what's past its notice date and the value a year, per company.
- Reading dates from an uploaded contract (AI drafts, a person confirms) is planned. It will fill the same fields.
