# Sprint 20: Acceptance learnings

- **Weeks:** 39–40
- **Goal:** Improve from the walkthroughs.
- **Status:** Engineering complete. Muzi's sign-off (milestone M4) waits for his walkthroughs.
- **Done when:** Muzi accepts the full journey on staging. Milestone M4.

Decisions: [ADR-0035](../adr/0035-acceptance-as-a-habit.md). Competitor review: [sprint-20](competitor-reviews/sprint-20-acceptance-learnings.md). Learnings and decisions: [acceptance/learnings.md](acceptance/learnings.md). Previews: [previews/sprint-20](previews/sprint-20/).

## Sub-sprints

| #    | Subject                        | Delivered                                                                                                                                                |
| ---- | ------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 20.1 | Fix and polish                 | From the rehearsal: the phone asks for each company's job types once while saving work for offline; AI drafting defaults to the current Sonnet model.    |
| 20.2 | Performance                    | Query budgets "as work grows" for jobs, a job's page and links, clients, ideas, workflows, approvals, inbox, routing rules, preferences and setup packs. |
| 20.3 | Decide changes for the rest    | Learnings and decisions; ADR-0035 (rehearsal and query budgets for every module, phone in the same sprint, feedback first); definition of done updated.  |
| 20.4 | Sign-off and go-live readiness | M4 sign-off checklist, open questions for Muzi, and the list of secrets staging needs.                                                                   |

## Verified

- **API:** all screens above make the same number of queries with 3 or 13 of everything (jobs, comments, clients, ideas, approvals).
- **Mobile:** saving several jobs from the same company for offline fetches its job types once.

## Personal data (POPIA)

No new personal data.

## Waits for Muzi

- The walkthroughs (Sprint 19 scripts) and the M4 sign-off.
- Answers to the open questions in [learnings.md](acceptance/learnings.md).
- The staging secrets listed there, given as secrets, not in chat.
