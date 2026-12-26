# Sprint 52: Public launch

- **Goal:** Open the doors to South African businesses (milestone M9).
- **Status:** Done. **Sprints 1 to 52 are built.** Launch day itself is Muzi pressing "Open the doors" once the launch checks pass.
  - Decision: [ADR-0145](../adr/0145-public-launch.md).
  - Previews: [previews/sprint-52](previews/sprint-52/) (sample data).

## Leader review

| Leader    | What they do                                                | Their gap                                                                   | What we built                                                                                   |
| --------- | ----------------------------------------------------------- | --------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------- |
| PagerDuty | On-call schedules and escalation; free for up to five users | A separate product to buy and keep in step; doesn't know our launch numbers | Pre-flight, one "Open the doors", a sign-up brake, the numbers to watch and the rota, inside HQ |

Details in the [competitor review](competitor-reviews/sprint-52-public-launch.md).

## Built

- **HQ → Launch:**
  - **Pre-flight:** launch checks, packages, free trial, Paystack live keys, WhatsApp sales number, 14 days of rota.
  - **Open the doors** switches on trials, opens self sign-up and sends sign-ups only to safeguarded cells, all in one step. Owners can open early with a written reason.
  - **Sign-ups:** open, or "Pause sign-ups (waitlist)" in one click. Paused sign-ups all get the same "WhatsApp us" answer.
  - **Watch closely:** sign-ups today and this week, trials, failing payments, incidents, late feedback and workspaces not reporting. Red when it matters.
  - **Support rota:** 14 days, on duty and backup. "On duty today" sits at the top.

## Verified

- **Opening the doors:**
  - Pre-flight starts with packages ready and the rest open.
  - Admins can't open early. Owners can't open early without a 20-character reason, nor without a trial set up.
  - With the trial chosen, an owner opens with a reason. Sign-ups open, the trial is on, safeguarded cells are required, it's audited, and the settings reach every cell.
- **Brake:**
  - The waitlist reaches the cells, and opening again works.
  - Support can't use the brake.
  - On the waitlist, a new and a known email get the identical answer, and no email is sent.
- **Rota:**
  - The same person can't be on duty and backup, and an unknown person is refused.
  - A day saved shows in 14 days and in "on duty today".
  - Finance can't edit it.
- **Also fixed:** tax invoice numbers could skip a number when a transaction rolled back, because they came from a database sequence. They're now counted per year under a lock, so they run without gaps, as SARS expects. This was found because the billing test met numbers taken by earlier tests.
- **Checks:**

  | Check                                 | Result              |
  | ------------------------------------- | ------------------- |
  | API tests                             | 1077 of 1077 passed |
  | PHPStan level 8                       | 0 errors            |
  | Turbo build, typecheck, lint and test | 28 of 28            |
  | Formatting                            | Passed              |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **For Muzi:** launch day is one button with the facts beside it, and a brake if anything goes wrong.

## Planned

- **Sprint 53:** every page polished role by role (HQ, each industry, each staff role), with KPIs and charts.
- **Phase 11:** Africa, about four sprints per country.
