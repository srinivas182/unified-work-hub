# Sprint 47B-1: My Buddy for staff

- **Goal:** One friendly assistant that answers and does what a person is allowed to do, by text or voice, with every change confirmed and audited.
- **Status:** Done.
  - Decision: [ADR-0136](../adr/0136-my-buddy.md).
  - Previews: [previews/sprint-47b1](previews/sprint-47b1/).

## Leader review

| Leader                         | What they do                                                                               | Their gap                                                             | What we built                                                                            |
| ------------------------------ | ------------------------------------------------------------------------------------------ | --------------------------------------------------------------------- | ---------------------------------------------------------------------------------------- |
| Microsoft 365 Copilot (Cowork) | Multi-step tasks within the person's permissions; sensitive actions previewed and approved | Copilot licence; approval only for some actions; agents built per app | Every change waits for a yes with the exact values; every module's actions included      |
| monday.com (sidekick)          | Assistant in every workspace; takes actions; apps add tools for it                         | Limited to exposed actions; no rule that each change waits for a yes  | Actions generated from the API for every module; runs as the person through the real API |

Details in the [competitor review](competitor-reviews/sprint-47b1-my-buddy.md).

## Built

- **Ask in your own words, or speak:** the assistant looks things up as you ("What's on my plate today?") and answers in a sentence or two.
- **Drafts, then waits:** a "Waiting for your yes" card lists each change in plain words with the exact values; "Yes, do it" or "Not now". It stops at the first step that fails and says why.
- **Action catalogue:** 140 actions from every module, generated from the module manifests and the OpenAPI spec; new everyday actions for jobs, tasks, approvals and search.
- **Its name and voice:** admins choose the name, picture, tone and language (seven South African languages); each person can give it a nickname. Always marked "AI".
- **One assistant:** the floating button opens "Ask …" and "Help and tours" together.

## Verified

- **Looks as the person:** "what's on my plate" runs their task list through the API and answers; nothing is drafted.
- **Confirm and audit:** a drafted change doesn't happen until confirmed; then it runs through the real route, the task is ticked off, and `buddy.plan.confirmed` is audited; a second confirm is refused.
- **Only what they may do:** staff don't see admin actions and a model asking for one gets nothing; made-up inputs are dropped.
- **Failure and cancel:** a failing first step stops the plan with the reason and changes nothing; a cancelled draft can't be confirmed.
- **Private:** another person, even a supervisor, can't open someone's conversation or confirm their plan; another workspace sees nothing.
- **Settings:** staff can set a nickname but not the company's settings; admins can; the name, nickname and language reach the assistant.
- **No AI key:** it says plainly where the key goes.
- **Checks:**

  | Check                                 | Result              |
  | ------------------------------------- | ------------------- |
  | API tests                             | 1040 of 1040 passed |
  | PHPStan level 8                       | 0 errors            |
  | Turbo build, typecheck, lint and test | 28 of 28            |
  | Formatting                            | Passed              |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **For staff:** ask like you'd ask a colleague; one tap to say yes.
- **For owners:** nothing changes without a person's yes, and every yes is in the audit log.

## Still to come in Sprint 47B

- **47B-2:** company and group bots, hand-over between companies, the HQ bot.
- **47B-3:** Buddy on the phone and WhatsApp, and the fifteen-task acceptance run.
