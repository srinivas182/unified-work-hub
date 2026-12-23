# Sprint 26-0: Close the Sprint 25 gaps

- **Goal:** Take 25B, 25C and 25D from 9 to 10 by fixing what held them back.
- **Status:** Done.
- **Done when:** Each gap is visible in previews and covered by tests.

Decision: [ADR-0062](../adr/0062-closing-sprint-25-gaps.md). Previews: [previews/sprint-26-0](previews/sprint-26-0/). Review: [Sprints 26–31 review](reviews/sprint-26-31-review.md).

## Leader review (summary)

| Gap              | Leaders do                                                                      | Their gap                                            | We built                                                                                                           |
| ---------------- | ------------------------------------------------------------------------------- | ---------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------ |
| Ticket thread    | Zendesk and Freshdesk thread every channel into the ticket.                     | Messaging channels are often paid add-ons.           | Later client emails and WhatsApps, and Inbox replies, show on the ticket once and reopen it.                       |
| Client photos    | Help centres take attachments on request forms.                                 | Usually a file field with no preview, desktop-first. | Up to 5 photos with previews and the phone camera, on the help page and when answering; thumbnails for both sides. |
| Repeat questions | Zendesk's Knowledge Builder scans solved tickets for article ideas (AI add-on). | Paid add-on.                                         | "Questions that keep coming back" groups fixed tickets and drafts one article from them, included.                 |
| Checklist "who"  | BambooHR and others assign onboarding tasks to roles and people.                | Separate HR tool.                                    | Owner, the person it's about, or a named person; the new starter's tasks move to them when they join.              |

## Verified

- **API:** 3 new tests (one thread both ways with reopening and no doubles; photos on the help page and replies, images only, visible to the team and the client; repeat groups and one draft from three tickets, isolated); staff test now checks tasks move to the new starter. Full suite 578 passed; PHPStan level 8 clean.
- **Web:** 4 new tests (photo checks; photo-only reply; drafting from a group; checklist "who"). 193 web tests pass.

## Rating

**10 / 10** on both ratings for these items; **25B, 25C and 25D re-rated to 10.**
