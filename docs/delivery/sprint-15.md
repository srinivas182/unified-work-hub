# Sprint 15: Build by chat and voice; custom forms

- **Weeks:** 29–30
- **Goal:** Owners describe changes in their own words.
- **Status:** Engineering complete, awaiting review.
- **Done when:** A 30-second voice note becomes a correct draft workflow that the owner checks and switches on.

Decisions: [ADR-0030](../adr/0030-ai-drafting-custom-fields-wording.md). Competitor review: [sprint-15](competitor-reviews/sprint-15-chat-voice-forms.md). Previews: [previews/sprint-15](previews/sprint-15/).

## Sub-sprints

| #    | Subject                 | Delivered                                                                                                                                                                                                                                  |
| ---- | ----------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| 15.1 | Words into workflows    | "Describe it and Claude drafts it" on Workflows. Claude drafts in the engine's own format, using the company's statuses, roles and fields. Invalid answers are retried once with the errors, then stopped with a plain message.            |
| 15.2 | Voice notes             | Record in the browser or upload a voice note. In the inbox, a WhatsApp voice note gets "Make a workflow draft". Speech to text runs through any OpenAI-compatible transcriber.                                                             |
| 15.3 | Review before it runs   | The draft opens in the builder with the words beside it: "Check every step, test it, then switch it on." "Ask Claude for a change" updates the draft from more words. Locked group steps still hold.                                       |
| 15.4 | Custom forms and fields | "Job forms" settings: fields per job type (text, long text, number, amount, date, choice, yes/no, phone, email; needed or optional). Shown on the new-job form and the job page, checked on the server, and offered as builder conditions. |
| 15.5 | Company wording         | Industry presets (IT services, legal, construction, property, logistics) on the company page. The words show in notifications ("New ticket for you") and in drafts.                                                                        |

## Verified

- **API:** voice note to draft (including the retry), then switch on and change by text; WhatsApp voice note from the inbox; "AI not switched on" answer; custom field checks and wording. Full-suite numbers are in the pull request.
- **Web:** drafting from typed words opens the builder; the plain "not switched on" message; money and yes/no fields read and shown correctly.

## Needs before live use

- `UWH_ANTHROPIC_API_KEY` and a transcription service (`UWH_TRANSCRIBE_*`) as secrets. Add both providers to the POPIA operator register.
- Muzi to try a real 30-second voice note in acceptance (Sprints 18–20).

## Carried forward

- **Sprint 16:** routing and work between companies; picking named people in the builder.
- **Sprint 17:** setup from a description reuses this drafting service.
