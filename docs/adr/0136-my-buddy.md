# ADR-0136: My Buddy, one assistant that drafts and the person confirms

- **Status:** Accepted
- **Date:** 2026-12-26
- **Sprint:** 47B-1
- **Builds on:**
  - ADR-0011 (AI drafts, humans approve);
  - ADR-0020 (permissions);
  - ADR-0045 (modules publish their actions);
  - ADR-0043 (platform keys, including the AI key).

## Context

Sprint 47B asks for one friendly assistant that answers anything and does any task a person is allowed to do, by text or voice, with every change confirmed and audited. Leaders now ship this (Microsoft 365 Copilot agents and Cowork, monday sidekick): actions run inside the person's permissions, and sensitive ones ask for approval first.

## Decision

1. **A Buddy module (cell).** `POST /buddy/messages` and `POST /buddy/voice` (the recording is turned into words first); `POST /buddy/plans/{id}/confirm` and `…/cancel`; `GET /buddy` for who the assistant is here; `PUT /buddy/nickname`; `PUT /buddy/settings` for admins (`buddy.settings.manage`).
2. **The action catalogue is generated, not hand-written.** `php artisan buddy:actions` reads every module's published actions and the OpenAPI spec and writes `resources/openapi/buddy-actions.json` (key, label, permission, method, path, inputs). It runs with `composer run openapi`, so CI catches drift. This sprint adds the everyday actions that were missing: my tasks, find jobs, add or change a job, add, change or finish a task, comment, what's waiting for my approval, approve or decline, ask for approval, search, my day.
3. **The model only sees what the person may do.** The list is filtered by the package, the company's switched-on modules and the person's permissions. Anything the model asks for that isn't on the list is dropped, and inputs an action doesn't take are removed.
4. **Looking runs at once; changing waits for a yes.**
   - GET actions run immediately, up to four per message; their results go back to the model marked as data, not instructions.
   - Other actions become a plan of up to five steps, shown with the action's own label, the model's plain summary and the exact values (ids hidden), waiting 15 minutes.
   - "Yes, do it" runs each step in order and stops at the first that fails. A row lock means a plan runs once, even with two taps.
5. **Every step runs as the person through the real API.** The runner hands an internal request to the HTTP kernel with the person's own session, CSRF token and tenant header, so the route's validation, policies, row-level security and the module's own audit all apply. Nothing is bypassed.
6. **Audited.** `buddy.plan.confirmed` (what, which actions, how many done) and `buddy.plan.cancelled`, alongside each module's own audit events.
7. **Private.** Conversations, messages, plans and nicknames have an `own_only` row-level security policy: not even admins can read someone else's.
8. **Who it is.** A group or company names it and picks a picture, tone and language (English, isiZulu, isiXhosa, Afrikaans, Sesotho, Setswana, Sepedi); each person can give it a nickname. The system prompt and the UI always say it's an AI.
9. **One assistant in the app.** The floating button opens it with two tabs: "Ask …" (the assistant) and "Help and tours" (the guide). Without the AI key, it says so and the guide works as before.

## Consequences

- New modules get the assistant by publishing actions in `module.json`; no assistant code changes.
- A model mistake can't change anything on its own: the person sees the exact change first.
- Each message makes one or two model calls; only the person's words, the action list and what they're allowed to see are sent, never for training.
- Company and group bots, the HQ bot, the phone and WhatsApp follow in 47B-2 and 47B-3.
