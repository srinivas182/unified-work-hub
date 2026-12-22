# Sprint 12: Dashboards and end-to-end hardening

- **Weeks:** 23–24
- **Goal:** Everyone sees what matters; the journey works end to end.
- **Status:** Engineering complete, awaiting review. Milestone M2 (full journey) passes as an automated test.
- **Done when:** The full journey (enquiry to close, across companies) runs end to end.

Decisions: [ADR-0027](../adr/0027-dashboards-search-offline.md). Review: [performance and security](../security/review-sprint-12.md). Competitor review: [sprint-12](competitor-reviews/sprint-12-dashboards-search-offline.md). Previews: [previews/sprint-12](previews/sprint-12/).

## Sub-sprints

| #    | Subject            | Delivered                                                                                                                                                      |
| ---- | ------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 12.1 | Dashboards         | Home module: My day, Team, Company and Group dashboards from published contracts (Work, Targets, Approvals, Inbox, Documents); permissions `home.dashboard.*`. |
| 12.2 | Group view         | Every company side by side (open, due today, late, over time target, on time %, approvals, finished this week) with a company filter.                          |
| 12.3 | Morning summary    | Weekday summary at a chosen hour on WhatsApp (text or `uwh_morning_summary` template) or email; private choices.                                               |
| 12.4 | Search             | One box: jobs, messages, documents; guest-safe; trigram indexes.                                                                                               |
| 12.5 | Offline jobs v1    | Phone keeps My work and job details; outbox for status and comments; idempotent comments; forgotten on sign-out.                                               |
| 12.6 | Review and journey | End-to-end test for M2; query budgets for new screens; fixes (WhatsApp update errors never block jobs, time targets follow priority, late clocks stay late).   |
| 12.7 | Screens            | Web: Home dashboards, search box and results, Morning summary settings. Phone: offline banner, saved jobs, "sent when back online".                            |

## Verified

- **API:** 338 tests (PHPStan level 8, Pint), including the journey test and query budgets.
- **Web:** 47 tests. **Mobile:** 31 tests.

## Needed before go-live

- Each group: WhatsApp template `uwh_morning_summary` (one variable).

## Carried forward

- **Sprint 13:** workflow engine.
- **Sprint 18:** staging load test.
- **Sprint 31:** penetration test.
