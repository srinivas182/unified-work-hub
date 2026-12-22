# Sprint 20E: Talking and running the group

- **Goal:** Chat and the inbox feel as easy as WhatsApp and email apps; HQ and ideas read at a glance.
- **Status:** Done.
- **Done when:** Chat has replies, reactions, seen ticks and the latest words in the list (web and phone); the inbox has saved replies and keyboard shortcuts; HQ opens on an overview with charts and cell health; ideas are a board people vote on.

Decisions: [ADR-0040](../adr/0040-chat-reactions-saved-replies-hq-overview.md). Competitor review: [sprint-20e](competitor-reviews/sprint-20e-talk-and-group.md). Scorecard: [ux-scorecard.md](ux-scorecard.md). Previews: [previews/sprint-20e](previews/sprint-20e/).

## Sub-sprints

| #     | Subject                     | Delivered                                                                                                                                                                                                                             |
| ----- | --------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 20E.1 | Chat like WhatsApp          | Bubbles in WhatsApp colours, day lines, names in groups, one tick sent and two blue ticks seen, reply with a quote, six quick reactions, edit for 15 minutes, remove; faces and latest words in the list; phone too (hold a message). |
| 20E.2 | Saved replies and shortcuts | "/" in the reply box opens saved replies with placeholders filled in; kept under Inbox settings; j/k, r, a, e, Ctrl+Enter and "?" in the inbox.                                                                                       |
| 20E.3 | HQ overview                 | HQ opens on tiles (customers, monthly revenue, seats, cells), new customers per week, customers by status, what needs attention, and cell health; icons in the HQ menu.                                                               |
| 20E.4 | Ideas board                 | Columns by status, most votes first, big vote buttons, faces; group admins drag cards between columns.                                                                                                                                |

## Verified

- **API:** 421 tests. New ones:
  - Replies, reactions (on and off again), seen marks and the latest message.
  - Nobody outside a chat can reply to it, react in it or see its reads, checked through the database as well.
  - Reactions stay inside the workspace.
  - Saved replies: kept by managers, used by staff, never shown to another company or workspace, and group-wide ones only for group-wide managers.
  - HQ overview: revenue, seats, attention and cell health, and only for HQ staff.
- Fixed in passing: unread counts now read only your own read mark.
- **Web:** 92 tests (chat ticks, reply and reaction; "/" saved reply; j/k and "?"; HQ overview; ideas board).
- **Phone:** 40 tests (replies, reactions, ticks).

## Personal data (POPIA)

- Seen ticks show the other members of a chat how far you've read in that chat only.
- Saved replies are company text. Names are filled in on the device when the reply is used.
- The HQ overview is counts only.
- Nothing goes to AI providers.
