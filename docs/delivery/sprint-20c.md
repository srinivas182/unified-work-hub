# Sprint 20C: A builder anyone can use, with AI

- **Goal:** Owners build and change workflows by saying what should happen, and read them as plain sentences.
- **Status:** Done.
- **Done when:** A workflow can be built and changed by chat or voice, with the steps shown as editable sentences, then tried and switched on with a confirmation; forms and rules are visual.

Decisions: [ADR-0038](../adr/0038-chat-first-builder.md). Competitor review: [sprint-20c](competitor-reviews/sprint-20c-chat-builder.md). Scorecard: [ux-scorecard.md](ux-scorecard.md). Previews: [previews/sprint-20c](previews/sprint-20c/).

## Sub-sprints

| #     | Subject             | Delivered                                                                                                                                                                             |
| ----- | ------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 20C.1 | Build by chat       | Chat beside a live flow; type or speak; each change listed as added, changed or removed and marked on the flow; "Try it"; "Switch on" after a summary. Works step by step without AI. |
| 20C.2 | Simple builder      | Steps as sentences with clickable blanks, "+" between steps with an icon menu, branches side by side, remove joins the gap. Read-only for people who can't change it.                 |
| 20C.3 | Templates and forms | Workflows page: "Tell me what should happen" first, workflows as cards, ready-made gallery that opens in the chat. Job forms: drag fields in, reorder, live preview.                  |
| 20C.4 | Rules as pictures   | Approval rules, time targets and routing rules shown as chips with arrows.                                                                                                            |

## Verified

- **Web:** chat drafts from words, then a change lists what was added and marks it; without AI a blank workflow is built step by step; inserting and removing steps keep the flow joined; the form designer adds, previews, reorders and saves; routing rules show as chips.
- Fixed a crash: newer browsers return a promise from smooth scrolling, which an effect returned.

## Personal data (POPIA)

No new personal data. Only the owner's words and the company's terms go to the AI, as in Sprint 15.

## Phone

On the phone, people make workflow drafts by sending a WhatsApp voice note (Sprint 15). Chat building on the phone waits for the recording module in the EAS build.
