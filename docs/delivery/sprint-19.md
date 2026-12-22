# Sprint 19: Acceptance walkthroughs

- **Weeks:** 37–38
- **Goal:** Muzi and his teams walk through their real scenarios.
- **Status:** Engineering complete. The walkthroughs themselves wait for Muzi.
- **Done when:** Each company has walked its main scenarios end to end on staging.

Decisions: [ADR-0034](../adr/0034-one-answer-for-consecutive-steps.md). Competitor review: [sprint-19](competitor-reviews/sprint-19-walkthroughs.md). Scripts: [acceptance/walkthrough-scripts.md](acceptance/walkthrough-scripts.md). Previews: [previews/sprint-19](previews/sprint-19/).

## Sub-sprints

| #    | Subject                  | Delivered                                                                                                                                                                 |
| ---- | ------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 19.1 | Walkthrough scripts      | Scripts A–D: Ekasi enquiry to close, Julocode work order, group inbox and triage, field staff on the phone. Roles, timings, what to expect, questions, an observer sheet. |
| 19.2 | Rehearsal                | Each script runs automatically on the acceptance workspace (`RehearsalTest`), so Muzi's session finds confusion rather than broken steps.                                 |
| 19.3 | Field staff on the phone | **Ideas and issues** screen: suggest, report, vote, see replies. Light, dark or like the phone, saved to the account so web and phone match.                              |
| 19.4 | Fast fixes               | One answer when the same person is asked at consecutive approval steps (ADR-0034). **Requests to sort** loads in a fixed number of queries.                               |

## Verified

- **API:** the three rehearsals pass end to end; an approver asked at two steps in a row answers once and both steps record it; the routed requests list keeps the same query count with 1 or 9 requests.
- **Mobile:** ideas and issues (list, send, vote, no-signal message), light/dark choice read and saved, dark theme keeps the company's brand colour.

## Personal data (POPIA)

No new personal data. Feedback from the phone uses the Sprint 18 records (the page is recorded as "mobile"). The light/dark choice is the existing personal preference.

## Previews

The phone preview is a drawing of the screen's layout in the app's own colours, not a device screenshot. The Expo app can't render in a browser here; device screenshots come with the EAS preview build.

## Waits for Muzi

- Running scripts A–D with Ekasi, Julocode and field staff, and filling in the observer sheet.
- Answering the questions in each script (Ekasi's words and limits, whether the companies charge each other).
