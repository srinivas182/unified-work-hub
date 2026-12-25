# ADR-0124: Compliance checks and certificates

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 44A

## Context

Sprint 44 adds a Compliance module. Two kinds of compliance aren't covered elsewhere:

- **Checks that repeat across the premises:** fridge temperatures every day, fire equipment every month, machine guards every week. Construction's site inspections (ADR-0047) belong to one job.
- **Certificates and licences that lapse:** an electrical COC, a liquor licence, tax compliance status, COIDA.

Leaders (SafetyCulture) sell inspections with corrective actions per user. Here, jobs, people and phones with an offline outbox already exist.

## Decision

1. **A new optional module, Compliance** (`app/Modules/Compliance`, off by default).
   - **Tables:** `compliance_checklists`, `compliance_runs` and `compliance_certificates` (RLS), plus `compliance_due` (ids and dates only, for the morning run).
   - **Permissions:** `compliance.check.do`, `compliance.record.view` and `compliance.record.manage`.
2. **Checklists are data** (ADR-0008).
   - **Shape:** a name, a place, up to 40 items (yes / no / n/a, a number with a range and unit, or text, optionally needing a photo), how often (day, week, month, 3 months, year), who does it (or anyone), and an owner.
   - **A library of starters:** eleven ready-made checks (fire equipment, first aid, fridge temperatures, kitchen closing, store opening, the medicine cold chain, infection control, school grounds, machine guards, forklift pre-use, OHS walk-through), named by key so industry packs can add them.
3. **Doing a check.**
   - **When:** a check due on a date can be done until the day before the next one is due.
   - **What fails:** "No", or a number outside its range. Each failed item (up to ten) becomes a job "Fix: …" for the owner; numbers out of range are high priority. The owner is told.
   - **Doing it twice:** a check already done for its period, or not yet due, is refused. The phone's id (`client_ref`) makes a resend count once.
4. **Missed checks.** Every morning at 06:20 SAST, `compliance:due` records each period that closed with nothing done as "missed" (up to 31 at a time) and tells the owner. On-time % over 30 days is done ÷ (done + missed).
5. **Certificates.**
   - **What's kept:** the kind, a reference, who issued it, when it was issued, when it expires (or never), and the copy behind 30-minute signed links.
   - **Before expiry:** a job "Renew: …" at 30, 60 or 90 days before (the owner chooses, 60 by default), then reminders 14 days before and on the day, to the owner and the company owners.
   - **Renewing:** new dates close the job and start the alerts again.
6. **On the phone.**
   - **Checks due now:** saved on the phone, so they open with no signal.
   - **Doing one:** big Yes / No / N/A buttons, numbers and photos. A check done with no signal waits in the outbox with its photos. When signal returns, the photos are sent first and then the check, once.
7. **Audit:** checklists added and changed, checks done, certificates added, changed and their copies.

## Consequences

- One place shows whether the business is keeping up: on-time %, what's due, fixes still open, certificates to renew.
- Industry packs (44C) switch Compliance on and add the checks their industry needs.
- POPIA records come in 44B, in the same module.
