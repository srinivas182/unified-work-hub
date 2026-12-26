# Sprint 51: Launch readiness

- **Goal:** Safe, fast and ready for the public, with every launch check visible in one place.
- **Status:** Done. The build work is complete. Four checks need people outside the build team: the outside pen test, the load test once staging is up, the recovery drill and the lawyer's review. HQ shows them until they're confirmed.
  - Decision: [ADR-0144](../adr/0144-launch-readiness.md).
  - Previews: [previews/sprint-51](previews/sprint-51/) (sample data).

## Leader review

| Leader  | What they do                                                   | Their gap                                                           | What we built                                                                                      |
| ------- | -------------------------------------------------------------- | ------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------- |
| Jobber  | Help centre with step-by-step guides and videos; help by email | A general product help centre; no WhatsApp line                     | Short task-first articles that say where to go in the app, search, and WhatsApp help from a person |
| HubSpot | Large knowledge base; onboarding plan on paid tiers            | Written for a large product; hard to find the one step that matters | Seven categories, 18 articles, steps and tips; linked from the guide                               |

Details in the [competitor review](competitor-reviews/sprint-51-launch-readiness.md).

## Built

- **HQ → Launch readiness:** ten checks, with a ring showing how many have passed.
  - **Built in:** the internal pen test, and the help centre.
  - **Worked out by the platform:** safeguards on every cell, the launch scope confirmed, industries confirmed by founding businesses, and the support line set.
  - **Confirmed with evidence:** the outside pen test, the load test, the recovery drill and the lawyer's review. Each takes a note and a link.
- **"Run on staging":** starts the load test in GitHub Actions with no command run by hand.
  - The pipeline makes its own synthetic workspace inside staging and masks the password.
  - It runs 200 people at once to the launch targets and writes p95, p99 and errors to the run.
- **Help centre (`/help-centre`):**
  - Search, seven categories and 18 articles: set up, import, go live, jobs, approvals, workflows, My Buddy, the inbox and WhatsApp, clients, quotes and invoices, leave, people and roles, copying a set-up, integrations, the phone app, privacy, signing in safely, and getting help.
  - Each article has steps, tips and "where to go". Linked from the guide.
- **Documents:**
  - [the outside pen-test brief](../security/pen-test-brief.md): scope, accounts, rules, what we already tested, and what we want back;
  - [the POPIA launch review](../security/popia-launch-review.md);
  - [support processes](../operations/support.md): ways in, answer-within times, escalation, and what support can't see.

## Verified

- **Launch readiness:**
  - It starts at 2 of 10, and evidence checks need a note.
  - Platform checks can't be ticked by hand: they turn green from real state (safeguards confirmed, support number set, scope confirmed, the one industry in the launch confirmed by its founding business).
  - It reaches 10 of 10, "ready", with four audited confirmations.
- **Load test:**
  - Without GitHub keys, HQ says what to add.
  - With them, HQ sends the exact dispatch for `load-test.yml` with people, people at once and duration, and records when it started.
  - A made-up duration is refused, and support can't start it.
  - The workspace command answers in one line of JSON and refuses on production.
- **Help centre:** every category has an article, the slugs are unique, and there's no "SLA". Searching "import staff" finds the import article, which opens with its steps and where to go.
- **Checks:**

  | Check                                 | Result              |
  | ------------------------------------- | ------------------- |
  | API tests                             | 1073 of 1073 passed |
  | PHPStan level 8                       | 0 errors            |
  | Turbo build, typecheck, lint and test | 28 of 28            |
  | Formatting                            | Passed              |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **For HQ:** one list answers "can we launch?", and why.
- **For customers:** answers in a few steps, or a person on WhatsApp.

## Planned

- **Book the outside pen test, run the load test once staging is up, and have the lawyer review** (confirm each in HQ).
- **Sprint 52:** public launch switches, the WhatsApp sales channel, the support rota and close monitoring.
