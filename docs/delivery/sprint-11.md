# Sprint 11: Approvals, time targets and escalation

- **Weeks:** 21–22
- **Goal:** Decisions in minutes; nobody has to chase.
- **Status:** Engineering complete, awaiting review.
- **Done when:** A R185 000 quote reaches Muzi on WhatsApp and is approved; a stalled job escalates on its own.

Decisions: [ADR-0026](../adr/0026-approvals-time-targets-escalation.md). Competitor review: [sprint-11-approvals-time-targets](competitor-reviews/sprint-11-approvals-time-targets.md). Previews: [previews/sprint-11](previews/sprint-11/).

## Sub-sprints

| #    | Subject                  | Delivered                                                                                                                                                                                                                               |
| ---- | ------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 11.1 | Approval chains          | Approvals module: rules by amount, type and company with ordered steps (any/all), group limits win, "who would approve?" preview, no self-approval.                                                                                     |
| 11.2 | Approve anywhere         | App; personal email links (hashed, single use, rate limited); WhatsApp Approve / Reject buttons tied to verified numbers (Inbox `WhatsAppActions` contract); quick-approve limit.                                                       |
| 11.3 | Time targets             | Targets module: working hours per company or group, South African public holidays, closed days, "pick up" and "finish" clocks, pause while waiting.                                                                                     |
| 11.4 | Reminders and escalation | 50 % reminder, 75 % warning, escalation chain in working time with an automatic summary; approvals reminded and escalated the same way.                                                                                                 |
| 11.5 | Screens                  | Web: Approvals (waiting for me, I asked, all), approval detail, "Ask for approval" and time target badge on jobs, Who approves what (with Try it), Time targets settings, public approval page. Phone: Approvals with Approve / Reject. |

## Verified

- **API:** 326 tests (PHPStan level 8, Pint). New tests cover the R185 000 WhatsApp approval end to end (wrong number refused, presses kept out of the inbox), rule choice and preview, email links and limits, reminders and escalation, privacy across companies and workspaces, holidays and working time, the stalled-job escalation and pausing.
- **Web:** 45 tests. **Mobile:** 28 tests.

## Needed before go-live

- Each group: create the WhatsApp template `uwh_approval_request` (body with two variables, quick replies Approve and Reject) and get it approved by Meta.

## Carried forward

- **Sprint 12:** dashboards (late work, approvals waiting) and the morning summary.
- **Sprint 13–14:** approvals and escalation as workflow steps in the builder.
- **Sprint 15:** AI-drafted escalation summaries (as drafts).
