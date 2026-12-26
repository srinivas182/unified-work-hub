# Sprint 49A: Go live

- **Goal:** The owner takes each company live with real work, with everything that's ready in view.
- **Status:** Done.
  - Decision: [ADR-0141](../adr/0141-go-live.md).
  - Previews: [previews/sprint-49a](previews/sprint-49a/) (sample data).

## Leader review

| Leader                                | What they do                                                              | Their gap                                                                    | What we built                                                                                                |
| ------------------------------------- | ------------------------------------------------------------------------- | ---------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------ |
| HubSpot (onboarding plan, checklists) | Onboarding plan on Home (Professional) and setup checklists with progress | Some subscriptions only; tasks are ticked by hand, not read from the account | Checks worked out from the workspace itself, per company, each linking to the fix; one "We're live" decision |

Details in the [competitor review](competitor-reviews/sprint-49a-go-live.md).

## Built

- **Settings → Go live:**
  - A ring shows how much is ready, and a banner says whether the hosting safeguards are confirmed.
  - A card per company has five checks: set up, staff, open work, WhatsApp or email, and starting point. Each open check says how to finish it, with "Do it".
- **"We're live":**
  - It stays off until the safeguards are confirmed.
  - It lists anything still open and asks "Go live anyway".
  - It records go-live day's numbers for each company, and tells HQ.
- **After going live:** "You're live", with a WhatsApp link to our support and its hours.
- **Home:** owners see "Getting ready to go live: 12 of 15 things ready · Continue" until they're live.

## Verified

- **Checks:** each company's checks start where they really are, and turn green as a job is added and the starting point saved.
- **Going live:**
  - Refused while the workspace is at set-up, and nothing is sent.
  - At "ready", going live sets the stage, measures all three companies, audits it and queues the report to HQ.
  - Saying it again does nothing.
  - Staff can't see or use it.
- **Control plane:**
  - It takes "live" only from the workspace's own cell (signed), and only from "ready".
  - It records the go-live date once.
- **Checks:**

  | Check                                 | Result              |
  | ------------------------------------- | ------------------- |
  | API tests                             | 1062 of 1062 passed |
  | PHPStan level 8                       | 0 errors            |
  | Turbo build, typecheck, lint and test | 28 of 28            |
  | Formatting                            | Passed              |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **For owners:** one page answers "are we ready?" for every company, and one button takes them live.

## Planned

- **49B:** HQ's pilot board, weekly check-ins, and fast fixes from pilot feedback.
