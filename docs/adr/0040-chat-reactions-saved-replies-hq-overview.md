# ADR-0040: Chat like WhatsApp, saved replies, and an HQ overview

- **Status:** Accepted
- **Date:** 2026-12-22
- **Sprint:** 20E
- **Related:** ADR-0021 (HQ console), ADR-0024 (WhatsApp and team chat), ADR-0033 (ideas and issues)

## Context

Team chat worked but looked basic: no replies, reactions or "seen" ticks, and a list of chat names without the latest words. Inbox replies were typed from scratch every time. The HQ console was tables only. Ideas were a long list.

## Decision

1. **Chat: replies, reactions and seen ticks.**
   - Messages may point to an earlier message in the same chat (`reply_to_id`).
   - Reactions use a short fixed set of emojis (👍 ❤️ 😂 🎉 🙏 ✅) in `chat_reactions`. Tapping one again takes it off.
   - The database still decides who sees what. Reactions are visible only through messages you may see. How far each member has read (`chat_reads`) is now visible to the other members of the same chat, for ticks, and to nobody else. Each person still writes only their own row.
   - The list of chats shows each chat's latest words, from one `DISTINCT ON` query.
2. **Saved replies** (`inbox_saved_replies`) belong to a company, or to the whole group when `company_id` is empty, with the usual company-scoped RLS.
   - Everyone who may reply can use them. People who manage mailboxes keep them.
   - Type `/` in the reply box to insert one. `{first_name}`, `{name}`, `{my_name}` and `{company}` are filled in on the device. Uses are counted so the most used come first.
   - The inbox also gets keyboard shortcuts (j/k, r, a, e, Ctrl+Enter, ?).
3. **HQ overview** (`GET /hq/overview`) gives counts only, never customer data:
   - customers by status and new customers per week;
   - monthly revenue from active subscriptions, and seats sold and used;
   - what needs attention: over seats, trials ending, new ideas;
   - each cell's health. A cell needs a look when a customer there hasn't reported usage for a day.

   The control plane publishes the counts through the `Customers` contract, and HQ adds its own subscription figures (module boundaries kept).

4. **Ideas as a board**: one column per status, most votes first. Group admins drag a card to change its status, or use the "Move to" list from the keyboard.

## Consequences

- Seen ticks show only that the others have read up to a point, not when each person read. That matches what WhatsApp shows by default.
- The emoji set is deliberately small. More can be added to `ChatReaction::EMOJI` without a migration.
- The HQ overview recounts on each request. That is fine at today's size. At thousands of customers, it moves to a nightly summary table.
