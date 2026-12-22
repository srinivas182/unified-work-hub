# Sprint 9: WhatsApp and team chat

- **Weeks:** 17–18
- **Goal:** Bring WhatsApp and chat into the work.
- **Status:** Engineering complete, awaiting review.
- **Done when:** A client's WhatsApp becomes a job; the team discusses it on the job; the client gets a reply.

Decisions: [ADR-0024](../adr/0024-whatsapp-team-chat-and-live-updates.md). Competitor review: [sprint-09-whatsapp-chat](competitor-reviews/sprint-09-whatsapp-chat.md). Guide: [connect WhatsApp](../guides/connect-whatsapp.md).

## Sub-sprints

| #   | Subject                | Delivered                                                                                                                                                                                                         |
| --- | ---------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 9.1 | Connect WhatsApp       | Cloud API mailboxes (number id, account id, encrypted token). Details checked with Meta. Webhooks sent to the workspace's own address. Signature and verify-token checks.                                         |
| 9.2 | WhatsApps in the inbox | One conversation per customer, reopened when they write. 24-hour window. Deduplication. Private media (queued download). Ticks that never go backwards. Replies; collision check; Make a job; `MessageReceived`.  |
| 9.3 | Templates and updates  | Approved templates from Meta (cached), sent with values. Free text refused after 24 hours. Automatic job updates by template when done or at every step.                                                          |
| 9.4 | Team chat              | Chat module: direct and group chats across companies. Privacy by row-level security (members only, admins included). Safe leave function. Mentions, edits, mute, unread counts.                                   |
| 9.5 | Live updates and push  | Reverb per cell on `/app/*` (edge, Caddy, Kubernetes). Signed channels per module. Ids-only events for inbox, jobs and chat. "Is replying" presence. Expo push tokens and `push` channel; lock-screen-safe texts. |
| 9.6 | Screens                | Web: live inbox and job pages, "is replying", WhatsApp ticks and template box, WhatsApp connect and job-update settings, Chat page. Phone: Chat list and chat, push sign-up and tap-to-open.                      |

## Verified

- **API:** 296 tests. New tests cover:
  - WhatsApp connect and webhook override; the verify handshake; signed webhooks only; duplicates; media; replies; ticks;
  - window closed means templates only; template values; job updates when done; history; other workspaces ignored;
  - chat privacy (API and raw SQL, admins included); group chats; mute and mentions; leave; edits; guests and other workspaces;
  - channel signing per person, company and job; ids-only broadcasts; push via Expo and token clean-up.
- **Edge:** 12 tests. **Web:** 37 tests. **Mobile:** 25 tests. 28 Turbo tasks green.

## Needed before go-live

- Meta: app secret, verify token, business verification; later, Tech Provider approval for Embedded Signup.
- Reverb keys per cell (`REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET`); EAS project id for push (optional `UWH_EXPO_ACCESS_TOKEN`).

## Carried forward

- **Sprint 10:** calendar and documents.
- **Sprint 11:** inbox routing rules and round-robin.
- **Sprint 15:** AI reply drafts.
- **Later:** inbox push from Microsoft and Google (instead of polling); live sockets on the phone; chat files; WhatsApp Embedded Signup.
