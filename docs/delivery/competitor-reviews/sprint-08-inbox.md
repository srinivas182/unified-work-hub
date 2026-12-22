# Competitor review: unified inbox (email)

**Sprint:** 8 **Reviewer:** CTO/architect (Claude) **Date:** 2026-12-22
**Focus:** one section per sub-sprint (see `sprint-08.md`). Based on the vendors' help pages and public comparisons, not hands-on trials.

## 8.1 Getting email in

|                            | What they do                                                                                                                                                                                         | Gap we can close                                                                                                 |
| -------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------- |
| **Odoo**                   | Each helpdesk team gets an email alias that creates tickets. Self-hosted databases need external mail servers for aliases.                                                                           | A forwarding address that works on day one with any provider, with no mail server to run.                        |
| **Bitrix24**               | Connect Gmail, Outlook, Office 365, Exchange or IMAP per user. Mail doesn't sync if nobody logs in. Copies not linked to tasks or CRM are deleted after a retention period that depends on the plan. | Server-side sync whether anyone is logged in or not. Retention follows the company's own settings, not the plan. |
| **monday.com**             | Emails & activities on CRM boards. Email to item mostly through marketplace add-ons.                                                                                                                 | Built in, for every company in a group.                                                                          |
| **Zoho (Desk, TeamInbox)** | Team inboxes connect mailboxes. Separate products for helpdesk and shared inbox.                                                                                                                     | One inbox feeds jobs directly: no second product to buy.                                                         |

**What we did:** forwarding addresses and one-click Microsoft 365 or Google connections, per company or for the group. Tokens are encrypted. "Needs connecting again" warnings mean mail never stops silently.

## 8.2 Working the shared inbox

|                                          | What they do                                                                     | Gap we can close                                                                                                           |
| ---------------------------------------- | -------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------- |
| **Freshdesk / Zoho Desk**                | Team inbox with assignment and "collision detection" (two agents on one ticket). | A collision check on every reply, at no extra cost: if the customer or a colleague wrote meanwhile, we ask before sending. |
| **Odoo (third-party shared-inbox apps)** | Take or release locks, statuses, workload views, sold as paid add-ons.           | Mine, Nobody yet and All views, and taking an email in one tap, built in.                                                  |
| **Bitrix24**                             | Filters by linked items; save to CRM or tasks.                                   | Company and group inboxes kept apart by the database (row-level security), not only by screen filters.                     |

**What we did:**

- Views: All, Mine and Nobody yet, plus status, mailbox and search filters.
- Statuses: open, waiting and done; the customer's reply reopens a conversation.
- Assignment rules, with notices that don't copy the email's content.
- Emails cleaned on arrival: no tracking images, no scripts.

## 8.3 Email to job

|                      | What they do                                                                            | Gap we can close                                                                                                          |
| -------------------- | --------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------- |
| **Bitrix24**         | Forward to a personal task address, or "create task" from webmail; the email is linked. | One tap from the shared inbox; the job links back to the email, and later emails show in the job's history.               |
| **monday.com**       | Outlook or Gmail add-ons create items with the email attached.                          | No add-on; works from the phone too.                                                                                      |
| **Zoho / Freshdesk** | Email is the ticket.                                                                    | Email becomes a job with the group's job types, numbering (EKA-42) and boards. A group inbox email can go to any company. |

**What we did:** `Work\Contracts\Jobs`, a job "source" link, and the `EmailReceived` event added to the job's history.

## 8.4 Replying

|               | What they do                      | Gap we can close                                                                                                                                  |
| ------------- | --------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Most**      | Reply from the connected mailbox. | Forwarding-only companies can reply too: from our sender under the company's name, with Reply-To the company's own address, so answers come back. |
| **Freshdesk** | Reply status per ticket.          | Pick "then mark as" (waiting, done, still open) in the reply box.                                                                                 |

**What we did:** saved-then-sent replies with retries, threading headers, provider sending, the forwarding fallback and the collision check.

## 8.5 Branded emails and joining

|                              | What they do                                     | Gap we can close                                                                                                                                                    |
| ---------------------------- | ------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Zoho One / Bitrix24**      | Account-level logo on system emails.             | Per-company branding inside a group: each company's own name, logo and colour.                                                                                      |
| **Slack / Google Workspace** | Join automatically with an allowed email domain. | The same, but never for public domains (Gmail, Outlook, MWEB, Telkom, Vodamail, Afrihost…). If the link is turned off before the person confirms, an admin decides. |
| **Most**                     | Admins check a pending list.                     | Admins are emailed at once with a "Review the request" button.                                                                                                      |

## 8.6 Screens

|                           | What they do            | Gap we can close                                                                                                                  |
| ------------------------- | ----------------------- | --------------------------------------------------------------------------------------------------------------------------------- |
| **Freshdesk / Zoho Desk** | Dense agent consoles.   | Plain words ("Nobody yet", "Waiting for them", "I'll take it", "Make a job"), list and reading pane, and empty states that teach. |
| **Bitrix24 mobile**       | Full webmail on mobile. | The phone shows what matters: emails that are mine or nobody's, read as plain text, take and reply.                               |

## Customisation (group, company, user)

- **Group:** a group inbox seen only by group roles; group emails can become jobs in any company.
- **Company:** its own mailboxes (several allowed), its own reply address and its own branding on emails.
- **User:** Mine / Nobody yet views, filters and search. Notices come only for emails you own.
- **Later:** routing rules and round-robin (Sprint 11 workflows), canned replies and AI drafts (Sprint 15), push (Sprint 9).
