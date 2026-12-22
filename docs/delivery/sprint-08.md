# Sprint 8: Unified inbox: email

- **Weeks:** 15–16
- **Goal:** Bring email into one shared inbox.
- **Status:** Engineering complete, awaiting review.
- **Done when:** An email to info@ appears in the inbox, becomes a job, and the reply goes out from the hub.

Decisions: [ADR-0023](../adr/0023-unified-inbox-email.md). Competitor review: [sprint-08-inbox](competitor-reviews/sprint-08-inbox.md).

## Sub-sprints

| #   | Subject                    | Delivered                                                                                                                                                                                                                                                                                                                                  |
| --- | -------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| 8.1 | Mailboxes                  | Inbox module. Forwarding addresses, delivered by the edge email worker as signed requests, with the edge key limited to opted-in routes. Microsoft 365 and Google OAuth through a shared relay, with single-use state tied to the person. Encrypted tokens and refresh; "needs connecting again". Sync every 2 minutes (delta or history). |
| 8.2 | Shared inbox               | One MIME parser for every provider. Threading by headers and provider thread; duplicates stored once. HTML cleaned (no images or scripts). Private attachments behind signed links. Views, statuses (reopen on reply), take and assign, notices. Row-level security for company and group inboxes.                                         |
| 8.3 | Email to job               | `Work\Contracts\Jobs` (createFromSource, find, note); job `source` link. A group inbox email can become a job in any company. `EmailReceived` adds later emails to the job's history.                                                                                                                                                      |
| 8.4 | Replies                    | Saved then sent (`SendReply`, with retries, marked failed at the end). Provider sending from the real address and thread. Forwarding fallback with Reply-To the company address. Threading headers. Collision check (409 `new-message`).                                                                                                   |
| 8.5 | Branded emails and joining | `MailBrand` and the `BrandsMail` layout on every workspace email. Approvers emailed when someone asks to join. Auto-approve by confirmed company email (never for public domains); falls back to an admin if the link is turned off.                                                                                                       |
| 8.6 | Screens                    | Web: inbox list and reading pane (sandboxed HTML), reply box with "then mark as", take, assign, "Make a job", inbox settings (connect, forwarding address, pause, disconnect), "From an email" link on jobs. Phone: emails that are mine or nobody's, read, take and reply.                                                                |

## Verified

- **API:** 278 tests. New tests cover:
  - forwarding setup and permissions; edge delivery, cleaning and attachments with signed links;
  - threading, duplicates, unknown and paused addresses; unsigned requests; the edge key refused on control-plane routes;
  - company and group inbox visibility; cross-workspace RLS;
  - take and assign rules and notices; replies through our sender with Reply-To and threading; the collision check; the customer's answer reopening the conversation;
  - Google and Microsoft connections through the relay (fake providers); state replay and wrong-person checks; encrypted tokens; refresh refusal leading to "needs connecting again"; provider sending;
  - email to job in both directions, including from the group inbox, and permissions;
  - approver notices, auto-approve with confirmation, already-confirmed members, public-domain refusal, the turned-off link fallback, and branded email rendering.
- **Edge:** 11 tests, including a request-signature vector shared with PHP.
- **Web:** 34 tests. **Mobile:** 23 tests. 28 Turbo tasks green.

## Needed before go-live

- A Microsoft app registration and a Google OAuth client (secrets: `UWH_MICROSOFT_CLIENT_ID/SECRET`, `UWH_GOOGLE_CLIENT_ID/SECRET`). Google verification for the Gmail scopes.
- Cloudflare Email Routing for `in.<domain>`, sending the catch-all address to the edge worker.

## Carried forward

- **Sprint 9:** push notifications from Microsoft and Google instead of polling; live inbox updates; "X is replying".
- **Sprint 11:** inbox routing rules and round-robin (workflows).
- **Sprint 15:** canned replies and AI reply drafts (a person approves before sending).
- **Later:** Microsoft shared mailboxes; IMAP for hosting-company mailboxes; attachments and signatures on replies.
