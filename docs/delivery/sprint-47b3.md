# Sprint 47B-3: My Buddy on the phone and WhatsApp, and the acceptance run

- **Goal:** The assistant on the phone and on WhatsApp, and the Sprint 47B done-when proven.
- **Status:** Done. **Sprint 47B is complete.**
  - Decision: [ADR-0138](../adr/0138-buddy-on-the-phone-and-whatsapp.md).
  - Previews: [previews/sprint-47b3](previews/sprint-47b3/) (the WhatsApp picture is an illustration with the exact texts from the test).

## Leader review

| Leader                         | What they do                                                     | Their gap                                               | What we built                                                          |
| ------------------------------ | ---------------------------------------------------------------- | ------------------------------------------------------- | ---------------------------------------------------------------------- |
| Microsoft 365 Copilot (Cowork) | On iPhone and Android: watch progress, approve or reject actions | Copilot licence and Microsoft apps; nothing on WhatsApp | The phone app and the company's WhatsApp number; answer YES to confirm |
| monday.com (sidekick)          | Built into the workspace, no setup                               | Only inside monday.com                                  | Field staff reach it where they already are                            |

Details in the [competitor review](competitor-reviews/sprint-47b3-buddy-phone-whatsapp.md).

## Built

- **Phone:** "My Buddy" in the app (More → You): ask, see "Waiting for your yes", tap "Yes, do it".
- **WhatsApp:** once a company switches it on, staff message the company number from their own work number; the assistant answers there, lists any change and waits for YES or NO. Customers, unknown numbers and "leave" are left to the inbox and the leave module.
- **"Yes" and "no" in words** answer a waiting draft anywhere, in English, isiZulu and Afrikaans.
- **Acting for someone safely:** a sign-in that lasts minutes, through the normal API, deleted straight after.
- **Catalogue fixes found by the acceptance run:** shared schemas followed; changes send only what changes.

## Verified

- **Done-when (automated acceptance run):** a staff member, a company admin and a group owner each complete five everyday tasks (looking up their work, approvals, search and their day; adding jobs and tasks, changing jobs, finishing a task, commenting, a job in another company); all nine changes confirmed, checked in the database, and audited.
- **WhatsApp:** off by default; on, "I finished the cable" drafts the change and "Yes" does it, audited, with no sign-in left behind; "no" cancels; customers and "leave" don't reach the assistant.
- **Permissions:** the run also showed a staff member can't change a job that isn't theirs; the assistant reports the refusal and changes nothing.
- **Also fixed:** e-invoicing readiness (45D) counted "recent" invoices by the UTC date, so for two hours after midnight in South Africa it missed today's invoices; it now uses the South African date, like invoicing does. Found because the checks ran just after midnight.
- **Phone:** sending, the waiting draft, confirming, and a plain message without signal.
- **Checks:**

  | Check                                 | Result              |
  | ------------------------------------- | ------------------- |
  | API tests                             | 1048 of 1048 passed |
  | PHPStan level 8                       | 0 errors            |
  | Turbo build, typecheck, lint and test | 28 of 28            |
  | Formatting                            | Passed              |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **For field staff:** a WhatsApp message and a YES.
- **For owners:** the same confirm-and-audit rule on every channel.

## Planned

- **The same fifteen tasks by real people on staging** (Sprint 48, pilot preparation).
- **Voice notes on WhatsApp** to the assistant, using the existing transcription.
