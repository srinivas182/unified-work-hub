# Competitor review: WhatsApp, team chat, live updates

**Sprint:** 9 **Reviewer:** CTO/architect (Claude) **Date:** 2026-12-22
**Focus:** one section per sub-sprint (see `sprint-09.md`). Based on the vendors' help pages, Meta's documentation and public comparisons, not hands-on trials.

## 9.1 Connecting WhatsApp

|                          | What they do                                                                                                                                                              | Gap we can close                                                                                                  |
| ------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------- |
| **Bitrix24**             | WhatsApp through Twilio, Edna or marketplace apps. One provider channel per Open Channel; extra numbers need extra channels. Templates are made in the provider's portal. | Meta's own Cloud API directly: no middleman markup, no second portal. Several numbers per company or group.       |
| **Zoho (Desk, SalesIQ)** | WhatsApp through paid integrations.                                                                                                                                       | Included, with the same inbox as email.                                                                           |
| **Odoo**                 | WhatsApp app (Enterprise) with templates.                                                                                                                                 | Webhooks go to each workspace's own address, so customers stay separate and nothing is shared between workspaces. |

## 9.2 WhatsApps in the inbox

|              | What they do                                                                                                              | Gap we can close                                                                                                           |
| ------------ | ------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------- |
| **Bitrix24** | Open Channels queue: agents reply from chat. The help page warns that replies after 24 hours "will not reach the client". | The 24-hour rule is enforced: after 24 hours free text is refused with a clear message, and templates are offered instead. |
| **Most**     | Delivery ticks.                                                                                                           | Ticks never go backwards, even when Meta's updates arrive out of order; voice notes and documents are saved privately.     |

## 9.3 Templates and updates

|                            | What they do                          | Gap we can close                                                                                                  |
| -------------------------- | ------------------------------------- | ----------------------------------------------------------------------------------------------------------------- |
| **Bitrix24 (Hello24 app)** | Send templates from the CRM timeline. | Automatic "your job is done" updates, chosen per number, sent only when the job came from that client's WhatsApp. |
| **Odoo**                   | Templates linked to records.          | Job number and status filled in automatically. A failed message never blocks the work.                            |

## 9.4 Team chat

|                                    | What they do                                                | Gap we can close                                                                                                           |
| ---------------------------------- | ----------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------- |
| **Bitrix24 Messenger / Zoho Cliq** | Rich chat; admins can often export or read chats.           | The database itself hides a chat from everyone outside it, admins included.                                                |
| **Odoo Discuss**                   | Channels and direct messages; privacy through access rules. | Chats across the group's companies, mute with mentions still getting through, no chat emails flooding inboxes (push only). |
| **monday.com**                     | Updates per item; no real direct messages.                  | Direct and group chats, plus live comments on every job.                                                                   |

## 9.5 Live updates and push

|                           | What they do                                       | Gap we can close                                                                       |
| ------------------------- | -------------------------------------------------- | -------------------------------------------------------------------------------------- |
| **Most**                  | Live updates through a third-party socket service. | Our own Reverb per cell; only ids travel, so nothing private leaks through the socket. |
| **Most**                  | Push notifications that show message text.         | Lock screens never show customer names, subjects or message text (POPIA).              |
| **Freshdesk / Zoho Desk** | "Agent is replying" indicators.                    | "Thandi is replying" on every conversation, never stored.                              |

## Customisation (group, company, user)

- **Group:** WhatsApp numbers for the whole group; group chats across companies.
- **Company:** its own numbers, templates and job-update rule ("when done" or "at every step").
- **User:** mute chats (mentions still notify); push on their own phone; live updates on whatever they have open.
- **Later:** Embedded Signup (one-click WhatsApp), chat files, chat on the phone with live sockets, WhatsApp buttons and catalogues.
