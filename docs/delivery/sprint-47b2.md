# Sprint 47B-2: Company and group assistants, hand-over, HQ assistant

- **Goal:** The assistant works for a company or the whole group, hands work to the right company, and our team has its own.
- **Status:** Done.
  - Decision: [ADR-0137](../adr/0137-company-group-and-hq-assistants.md).
  - Previews: [previews/sprint-47b2](previews/sprint-47b2/).

## Leader review

| Leader                | What they do                                                  | Their gap                                                         | What we built                                                                |
| --------------------- | ------------------------------------------------------------- | ----------------------------------------------------------------- | ---------------------------------------------------------------------------- |
| monday.com (sidekick) | Board- and item-level context across a workspace              | One account context; no companies in a group to hand work between | Hands work to the right company by itself, only among the person's companies |
| Microsoft 365 Copilot | Works across Microsoft 365 within permissions; agents per app | People must pick the right agent as agents multiply               | One assistant; "Working in" a company or the whole group; HQ has its own     |

Details in the [competitor review](competitor-reviews/sprint-47b2-assistants.md).

## Built

- **Company and group:** "Working in" picks a company or the whole group; as the group's assistant it answers across companies.
- **Hand-over:** when work belongs to another of the person's companies, it switches and says so, then carries on there.
- **HQ assistant:** "Ask HQ" in the HQ console answers about customers, cells, health and security reports from what the staff member may see, links to the right page, and never changes anything.

## Verified

- **Hand-over:** someone in Ekasi and Julocode asking about Julocode work is moved to Julocode, told so, and the second answer uses Julocode's actions; someone only in Ekasi isn't moved and never sees Julocode listed.
- **Group:** with no company chosen, it answers as the group's assistant with every company listed.
- **HQ:** support staff can look customers up but not use the security tool; links outside HQ are dropped; HQ sign-in is required.
- **Checks:**

  | Check                                 | Result              |
  | ------------------------------------- | ------------------- |
  | API tests                             | 1044 of 1044 passed |
  | PHPStan level 8                       | 0 errors            |
  | Turbo build, typecheck, lint and test | 28 of 28            |
  | Formatting                            | Passed              |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **For people in several companies:** they don't have to think about which company; it switches and tells them.
- **For HQ:** answers in a sentence, with a link to act.

## Still to come in Sprint 47B

- **47B-3:** Buddy on the phone and WhatsApp, and the fifteen-task acceptance run.
