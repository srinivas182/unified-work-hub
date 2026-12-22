# ADR-0041: Change things where you see them: resize, drag, drill down, approve several

- **Status:** Accepted
- **Date:** 2026-12-22
- **Sprint:** 20F
- **Related:** ADR-0037 (visual work), ADR-0038 (chat-first builder), ADR-0025 (approvals)

## Context

Several screens showed the right picture but still sent people to a form to change it:

- calendar events couldn't be stretched;
- documents were a list;
- charts couldn't be clicked;
- workflow runs were lines of text;
- simple-builder steps couldn't be moved;
- routing rules were read as sentences but edited as a form;
- approving five things on the phone meant five rounds of taps.

## Decision

1. **Calendar.**
   - The day view draws each event as a block as long as it lasts, with overlapping events side by side.
   - Dragging the bottom edge changes the end time in 15-minute steps. The same check and update as moving applies, and attendees are told.
   - "15 min shorter/longer" buttons do the same from the keyboard.
2. **Documents** show as cards with a preview, a status badge and signing progress with faces. The preview uses the existing signed, short-lived link in a sandboxed frame.
3. **Drill-down through the address.**
   - Tiles and "open jobs per person" bars link to the jobs list with filters in the URL (`owner`, `due`, `company`). The jobs page reads them and shows "Showing … · Show all".
   - No new endpoint: the list uses the same filters and the same permission checks.
4. **Workflow runs as a picture.** Each step is a node with its icon, coloured by what happened (done, waiting, skipped, stopped), with times and how long each wait took. A row of coloured dots summarises each run in the list.
5. **Moving steps in the simple builder.**
   - Plain steps (task, message, escalation, handover) can be dragged onto any "+" or moved with up/down buttons.
   - Branching steps (yes/no, approval) stay where they are, because moving them would silently re-route their branches. People change those by chat or in the advanced builder.
6. **Routing rules are edited as the sentence they're read as.** The channel, words (as chips), company, who gets it and the pick between companies are all blanks in one sentence.
7. **Approve several at once** (`POST /approvals/decide-many`, at most 50).
   - Each approval is checked and decided exactly as if approved on its own, so one refusal doesn't stop the rest.
   - Rejecting always needs a reason, so it stays one at a time.
   - The phone gets "Approve several", with pick all.

## Consequences

- Drill-down links can be bookmarked and shared, and they respect the viewer's permissions.
- Bulk approval keeps the per-approval audit trail and notifications, because it calls the same service once per approval.
