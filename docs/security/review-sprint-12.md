# Performance and security review: Sprint 12

**Date:** 2026-12-22 **Reviewer:** CTO/architect (Claude) **Scope:** everything built in Sprints 1–12, with the full journey (enquiry to close, across companies) as the test case.

## How we checked

- **End-to-end test** (`tests/Feature/Journey/EnquiryToCloseTest.php`): WhatsApp enquiry → job → linked job at another company → site visit → quote approved by the group owner on WhatsApp → time target missed and escalated → dashboards and search → done, client told on WhatsApp → the other company's staff can't see the job. Runs in CI on every change.
- **Query budgets** (`tests/Feature/Platform/QueryBudgetTest.php`): the busiest screens, now including the group dashboard, my dashboard, search and approvals, must make the same number of queries with 5 or 45 people, within a fixed budget.
- **Cross-tenant tests** for every new table (approvals, time targets, home preferences): raw SQL from another workspace sees nothing.
- **Dependency audits:** `composer audit` clean. `pnpm audit --prod` shows 6 moderate advisories, all in build and test tools of the phone app (Expo fingerprinting, Jest's glob/minimatch); none ship in the apps. Tracked for Expo's next update; not overridden, to avoid breaking the Expo toolchain.
- **Static analysis:** PHPStan level 8, TypeScript strict, CodeQL, secret scanning in CI.

## Findings and fixes

| #   | Finding                                                                                                            | Severity             | Fix                                                                                                       |
| --- | ------------------------------------------------------------------------------------------------------------------ | -------------------- | --------------------------------------------------------------------------------------------------------- |
| 1   | A WhatsApp job update failing at Meta (outage, expired token) made the job change itself fail with a server error. | High                 | The listener now catches every error and reports it; the job change always succeeds (Sprint 9's promise). |
| 2   | Making a job urgent after it was created didn't start its time target.                                             | Medium               | Work publishes `JobPriorityChanged`; Targets moves the clock to the new rule and keeps the time used.     |
| 3   | An overdue clock's due time moved to "now" on each check, so dashboards counted it as not late.                    | Medium               | The due time is kept once over time.                                                                      |
| 4   | "Contains" searches on job titles, conversation subjects and document titles would scan tables as workspaces grow. | Medium (performance) | Trigram (pg_trgm) GIN indexes.                                                                            |
| 5   | Job reference search needed the exact reference.                                                                   | Low (usability)      | Prefix match (`EKA-4` finds `EKA-42`).                                                                    |
| 6   | A comment sent twice by a phone with a bad connection could appear twice.                                          | Low                  | Idempotent `client_ref` per job.                                                                          |

## Checked and fine

- **Public endpoints** (approval links, signing links, WhatsApp webhook) are rate limited, take POST for actions, and accept only hashed, expiring, single-use tokens. WhatsApp presses are accepted only from the approver's verified number.
- **Answers never reveal whether an account exists** (unchanged; covered by tests).
- **Push texts** carry no client names, amounts or message content.
- **Dashboards and search** only use other modules' published contracts, each applying the viewer's access; guests can't search messages or documents.
- **Background work** (time targets, approvals, morning summaries) runs inside one workspace's tenant context at a time; scheduler tables hold only ids and times.

## Still to do (tracked)

- Load test against the staging cluster (k6 baseline in `docs/operations/load-test-baseline.md`) once staging exists (Sprint 18).
- External penetration test before the pilot (Sprint 31 security checkpoint).
- Expo toolchain advisories (see above).
