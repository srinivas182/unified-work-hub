# Competitor review: routing and work between companies

**Sprint:** 16 **Reviewer:** CTO/architect (Claude) **Date:** 2026-12-22
**Focus:** one section per sub-sprint (see `sprint-16.md`). Based on vendors' help pages and public comparisons, not hands-on trials.

## 16.1 Front-door routing

|                   | What they do                                                                                                             | Gap we can close                                                                                          |
| ----------------- | ------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------- |
| **Zoho Desk**     | Direct assignment and round robin (sequential, load-based, skill-based) within a department; a set order of automations. | Routing across the separate companies of a group, from one inbox, with the reason shown for each request. |
| **Bitrix24**      | Open channels route chats to an employee queue: evenly, exactly as queued, or to everyone.                               | Email and WhatsApp in one front door; words, channel and known client decide the company.                 |
| **Odoo Helpdesk** | Teams auto-assign tickets (equal count, equal open tickets) or dispatch by tags.                                         | Same balancing, but also across companies, with a test box.                                               |

## 16.2 Requests needing two companies

|          | What they do                                               | Gap we can close                                                                                                      |
| -------- | ---------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------- |
| **Most** | One ticket, one team; splitting is manual (copy or merge). | A request that fits rules for two companies becomes linked jobs automatically, and each side sees the other's status. |

## 16.3 Triage with a time limit

|                    | What they do                                                          | Gap we can close                                                                                                                                                               |
| ------------------ | --------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **Zoho, Bitrix24** | Unassigned queues; idle-time forwarding to the next agent (Bitrix24). | "Not sure" requests wait with a working-time limit, escalate once to the group owner, and can be sent to several companies in one step. Groups can hold everything for review. |

## 16.4 Who gets the job

|               | What they do                                        | Gap we can close                                                                                               |
| ------------- | --------------------------------------------------- | -------------------------------------------------------------------------------------------------------------- |
| **Zoho Desk** | Load-based, sequential and skill-based round robin. | The same three, set per rule and company, in plain words, plus picking between companies by turns or workload. |
| **Odoo**      | Balanced or random; tags per member for expertise.  | Skills per person per company, with a fallback when nobody has the skill.                                      |

## 16.5 Work orders, transfers, shared clients

|          | What they do                                                               | Gap we can close                                                                                                                                           |
| -------- | -------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Most** | One company per account; multi-company setups share everything or nothing. | Work orders between companies with progress shown back; transfer with full history and a new number; one client list for the group with a "usual company". |

## Recommendations adopted

1. Rules the group writes, shown with the reason for every request; no AI auto-routing (POPIA, trust).
2. Option to hold every request for a person to check.
3. Linked jobs for split requests; each company keeps its records private.
4. Triage time limit in working time, escalating once.
5. One email or number per client, so routing never guesses.

Sources: Zoho Desk help (assignment rules, round robin types); Bitrix24 helpdesk (Open Channels queue and distribution modes); Odoo documentation (Helpdesk automatic assignment, dispatch by tags).
