# ADR-0038: Build workflows by chat, edit them as sentences

- **Status:** Accepted
- **Accepted:** 2026-12-22 by product owner ("Builder can it be with AI also: u text or tell scenario chat it can build?")
- **Date:** 2026-12-22
- **Deciders:** Product owner, CTO/architect

## Context

The visual builder (Sprint 14) worked like the leaders' builders: a step palette, a canvas and a settings panel. Owners found it hard. AI drafting (Sprint 15) existed, but it was a card that made one draft and then sent people to that builder. monday.com and Zoho both let people describe automations in words now, but editing still happens in their builders.

## Decision

- **Chat first.** "Tell me what should happen" opens a chat (`/workflows/new`, `/workflows/{id}/chat`).
  - Type or speak, and Claude drafts. The flow appears beside the chat.
  - Each further message changes the draft. The reply lists what was added, changed or removed in plain words, and changed steps are marked on the flow. Moving a step's link doesn't count as a change.
  - The same endpoints as Sprint 15 are used (`workflows/drafts/text|voice` with `workflow_id`), so the same safeguards apply: only words and company terms go to the AI, and every draft passes the same checks.
- **Without AI** (no key set), the chat says so and starts a blank workflow ("when a job is created") to build step by step. Nothing is hidden behind AI.
- **Steps as sentences.** The simple builder shows each step as a sentence with underlined blanks: who, what, when, the message, the condition.
  - "+" between steps adds one from a short menu with icons.
  - Branches sit side by side ("If yes" / "If no", "If approved" / "If not approved").
  - Removing a step joins what came before to what came after.
  - The same view, read-only, shows on the workflow page for people who can't change it.
- **The detailed builder stays**, behind "Advanced", for locked group steps and fine control.
- **Switching on is always a person's confirmation.** It shows the plain-words summary first (ADR-0011). "Try it" runs the draft against a sample urgent job and sends nothing.
- **Forms and rules are visual too.**
  - Job forms: drag fields in from a palette, reorder them, and see a live preview of what staff will fill in.
  - Approval rules, time targets and routing rules show as chips with arrows (what starts it → who → then who).

## Consequences

- Owners can build and change workflows without learning the builder. The sentence view is also how people read what a workflow does.
- On the phone, people make workflow drafts by sending a WhatsApp voice note (Sprint 15). A phone screen for chat building waits for the recording module in the EAS build.
