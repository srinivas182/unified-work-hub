# ADR-0125: POPIA records

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 44B

## Context

POPIA puts three duties on every company that keeps it busy all year:

- **An Information Officer,** registered with the Information Regulator.
- **Answering requests:** people's requests to see, correct or delete their information, and PAIA requests for records. They're due in 30 days, and the time can be extended once by up to 30 more (PAIA s26).
- **Reporting security compromises:** to the Regulator and the people affected, as soon as reasonably possible (s22). Since 1 April 2025 this goes through the Regulator's eServices portal, whatever the risk.

It also expects a clear record of how personal information is used. Leaders (OneTrust, GDPR Register) are enterprise privacy platforms sold by demo.

## Decision

1. **POPIA records live in the Compliance module** under a new permission, `compliance.popia.manage`, for owners and admins by default. Each company is its own responsible party.
2. **Tables (RLS):**
   - `popia_profiles`: the Information Officer, deputies, registration date and reference, and the PAIA manual date and link;
   - `popia_activities`: the register of processing;
   - `popia_requests`;
   - `popia_breaches`.
3. **The register.** Each entry holds what, what for, whose, which kinds of information, why the company may use it, who it's shared with, whether it leaves South Africa, how long it's kept and the safeguards.
   - **Special information:** health, children, biometric, criminal and beliefs are flagged as special (s26, s34).
   - **Suggestions:** seven starters (staff and payroll, clients, messages, cameras; expenses, leave and bookings when those modules are on), added in a tap.
4. **Requests.**
   - **Logging one:** due 30 days after it was received. A high-priority job goes to the Information Officer, and the morning run reminds them a week before and on the day.
   - **Extending:** once, by 30 days, with a reason, only before the time runs out.
   - **Closing:** done or refused, with the outcome. This closes the job.
5. **Security compromises.**
   - **Recording one:** makes an urgent job for the Information Officer that links the eServices portal, and tells the officer and the owners. The message carries no personal details.
   - **Two steps:** reported to the Regulator (its reference is required) and people told (how is required). The job closes when both are done.
   - **What the app doesn't do:** submit to the Regulator. The report itself is made on the Regulator's portal; the app keeps the record.
6. **What's still to do,** shown in plain words: name the officer, register them, fill in the register, publish the PAIA manual, finish a report.
7. **Audit:** every change to the set-up, the register, requests and compromises.

## Consequences

- An owner can see in one place whether the company meets POPIA's day-to-day duties, and nothing slips: requests and compromises become jobs with deadlines.
- A public request form for people, and consent records, are planned.
