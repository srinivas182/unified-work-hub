# Sprint 18: Acceptance preparation

- **Weeks:** 35–36
- **Goal:** Muzi's companies modelled end to end on staging.
- **Status:** Engineering complete. Agreeing the rules and measures waits for Muzi.
- **Done when:** All three companies set up on staging from the pack with sample data.

Decisions: [ADR-0033](../adr/0033-feedback-imports-acceptance.md). Competitor review: [sprint-18](competitor-reviews/sprint-18-acceptance-prep.md). Acceptance documents: [acceptance/](acceptance/). Previews: [previews/sprint-18](previews/sprint-18/).

## Sub-sprints

| #    | Subject              | Delivered                                                                                                                                          |
| ---- | -------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------- |
| 18.1 | IT services pack v1  | Ekasi ("IT support and networks") and Julocode ("Apps and software") mapped onto the packs; questions to confirm in the walkthrough.               |
| 18.2 | Gatsheni group rules | Approval limits (quotes from R100 000, purchases from R20 000), time targets, routing, proposed for Muzi to agree.                                 |
| 18.3 | Imports              | Clients from CSV: check, then add, no duplicates. Staff: a CSV upload fills the bulk invite list.                                                  |
| 18.4 | Baseline measures    | Proposed measures, how to take them by hand before the pilot and from the app during it, and pilot targets.                                        |
| 18.5 | Ideas and issues     | Buttons in the guide on every page; ideas board with votes; private issues; group admin answers; HQ triage without names, with answers going back. |
| 18.6 | Staging set-up       | `uwh:acceptance-workspace` builds all three companies through the real API, with sample data.                                                      |

## Verified

- **API:** the acceptance command sets everything up (packs, rules, routing approved, clients, jobs); feedback visibility, votes, answers, HQ copy without names, signed answers back; client import check and add; HQ inbox (hosting cell only, answers pushed back).
- **Web:** voting and suggesting from the page, CSV staff contacts, the client import check and add.

## Waits for Muzi

- Agreeing the group rules and baseline measures.
- Real mailboxes and WhatsApp numbers for staging (as secrets).
