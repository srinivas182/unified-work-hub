# ADR-0030: Drafting workflows from words and voice, custom job fields and company wording

- **Status:** Accepted
- **Accepted:** 2026-12-22 by product owner (standing approval for Sprints 11–20)
- **Date:** 2026-12-22
- **Deciders:** Product owner, CTO/architect

## Context

Sprint 15: owners describe changes in their own words. Done when: a 30-second voice note becomes a correct draft workflow that the owner checks and switches on. The competitor review ([sprint-15-chat-voice-forms](../delivery/competitor-reviews/sprint-15-chat-voice-forms.md)) found that monday.com, Zoho and Bitrix24 all turn plain words into automations or tasks, but none takes a WhatsApp voice note from the owner straight into a reviewable process, and AI-made steps often take effect with little review.

## Decision

- **Words in, draft out, people decide (ADR-0011).** Typed words, a recorded or uploaded voice note, or a WhatsApp voice note already in the inbox (`POST /workflows/drafts/{text,voice,inbox-audio}`) become a _draft_ workflow, or a draft change to an existing one. The draft always opens in the builder with the words shown beside it. Nothing runs until a person with `workflows.workflow.publish` tests it and switches it on. Locked group steps (ADR-0029) still apply to drafts.
- **The model writes the same JSON the engine runs (ADR-0028).** `Drafter` gives the model the step types, the company's statuses, roles and custom fields, and the words. It validates the answer with `Definition`. If the answer is invalid, it retries once with the errors and then stops with a plain message. Steps are laid out on the canvas in rows. No customer-specific code (ADR-0008).
- **Providers behind small interfaces.** `App\Support\Ai\LanguageModel` (Anthropic Messages API by default, model configurable) and `Transcriber` (any OpenAI-compatible `/audio/transcriptions` service, e.g. Whisper). When they are not configured, the endpoints answer 503 `ai-unavailable` with "build it in the builder" and nothing changes. Rate limit: 6 drafts a minute per person.
- **Custom job fields.** Each job type can hold a list of fields: short or long text, number, amount (stored in cents), date, choice, yes/no, phone or email, each optional or needed. They are checked on the server when jobs are created and changed, shown on the new-job form and the job page, and offered as conditions in the builder (`job.custom.<key>`; amounts in rand). A field's short name is fixed when it is added, so renaming the label doesn't break workflows.
- **Company wording.** Companies rename terms (job → ticket, matter, work order; client → tenant; visit → call-out, consultation…). Industry presets (IT services, legal, construction, property, logistics) fill the words in one step for the owner to check. The words show on screens and notifications, and Claude uses them when drafting.

## POPIA

- Only the owner's own words (or the transcript of their voice note) and the company's vocabulary (status names, role names, custom field labels) go to the AI provider. No client records, messages, contact details or job contents are sent.
- The Anthropic API does not use API inputs or outputs for model training by default. The transcription provider must be configured with the same commitment (no training, no retention beyond processing) before it is switched on in production. Both providers go on the operator register.
- Voice notes are sent to the transcriber and not stored by this feature. The transcript is returned to the person and not kept. The resulting workflow is audited as any other.

## Consequences

- Owners can change how work runs by talking, for example from a WhatsApp voice note while on site, and still check every step before it takes effect.
- The same fields and words drive forms, workflows and drafting, so one change in settings shows up everywhere.
- Quality depends on the model. Validation, a single retry, the builder review and the test run keep wrong drafts from ever running. Usage and costs are monitored per group from the pilot.
