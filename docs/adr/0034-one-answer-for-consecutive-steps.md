# ADR-0034: One answer when the same person is asked at consecutive approval steps

- **Status:** Accepted
- **Accepted:** 2026-12-22 by product owner (standing approval for Sprints 11–20)
- **Date:** 2026-12-22
- **Deciders:** Product owner, CTO/architect

## Context

The Sprint 19 rehearsal of Ekasi's scenario found a loop in the approval rules agreed in Sprint 18 ("Big quotes need Muzi": company owner, then group owner).

- When the company owner (Lerato) asks for approval herself, she can't approve her own request (ADR-0019). The company-owner step falls back to the group owner (Muzi).
- Muzi approved step 1 and was then asked again at step 2 for the same quote.

That's two notifications and two answers for one decision. It would happen in every company where the owner raises quotes, which is most small companies. Zoho Books moves an approval through each level in order and offers admins a "Final Approve" that skips the remaining levels, but it doesn't merge repeated approvers on its own.

## Decision

- When a step is approved and the same person is an approver at the next step, their approval counts there too.
  - The next step records a decision for them, marked "Approved at the step before", through the same channel.
  - If that settles the step (mode "any", or they were the only approver), the request moves on, possibly more than once.
  - If the step needs everyone (mode "all") and others are still asked, only the others are asked.
- Nothing is skipped silently: each step still shows who approved it, and the audit log and job activity are unchanged.
- Rejecting still ends the request at the step where it happened.

## Consequences

- Owners of small companies answer each decision once.
- A rule that deliberately wants the same person to confirm twice is not supported. No walkthrough or competitor needs it. If one does, it becomes a per-rule setting (data, ADR-0008).
- Covered by `ApprovalsTest` ("asks the group owner once…") and the acceptance rehearsal.
