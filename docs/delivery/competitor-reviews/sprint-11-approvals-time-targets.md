# Competitor review: approvals, time targets and escalation

**Sprint:** 11 **Reviewer:** CTO/architect (Claude) **Date:** 2026-12-22
**Focus:** one section per sub-sprint (see `sprint-11.md`). Based on vendors' help pages and public comparisons, not hands-on trials.

## 11.1 Approval chains

|                                             | What they do                                         | Gap we can close                                                                                                   |
| ------------------------------------------- | ---------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------ |
| **Zoho (Approvals in CRM, Books, Creator)** | Approval rules per app; multi-level by criteria.     | One set of rules across the group, used by every module that asks. Group limits always win for big amounts.        |
| **Odoo (Approvals app)**                    | Approval types with approvers and minimum approvals. | Roles look across companies (the group owner) without duplicating rules per company; "who would approve?" preview. |
| **monday.com**                              | Approvals built from automations and status columns. | Real chains with steps, any/all, reminders and escalation, without building automations.                           |

## 11.2 Approve anywhere

|                     | What they do                                       | Gap we can close                                                                                   |
| ------------------- | -------------------------------------------------- | -------------------------------------------------------------------------------------------------- |
| **Most**            | In the app and by email notification; mobile apps. | WhatsApp buttons from the company's own number, accepted only from the approver's verified number. |
| **Zoho / Bitrix24** | WhatsApp needs paid connectors.                    | Included. Email links that can't be replayed; a limit above which only the app is allowed.         |

## 11.3 Time targets in working hours

|                                       | What they do                                           | Gap we can close                                                                                                  |
| ------------------------------------- | ------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------- |
| **Zoho Desk / Freshdesk (reference)** | Business hours and holiday lists you type in yourself. | South African public holidays built in (Easter, Sunday rule, declared days) with company closed days on top.      |
| **Odoo Helpdesk**                     | SLA policies by team and priority.                     | Per company or group, by job type and priority, pausing while waiting for the client. Plain words: "time target". |

## 11.4 Reminders and escalation

|          | What they do                    | Gap we can close                                                                                                                          |
| -------- | ------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------- |
| **Most** | Escalation emails to a manager. | A chain (supervisor, company owner, group owner) in working time, each alert with a summary that says what's wrong and who already knows. |

## Recommendations taken into the build

- Approve where you are (app, email, WhatsApp) without weakening security.
- Group limits as rules, not training.
- Count only working time, the South African way.
- Every escalation explains itself.
