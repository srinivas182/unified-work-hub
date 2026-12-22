# Competitor review: build by chat and voice, custom forms, company wording

**Sprint:** 15 **Reviewer:** CTO/architect (Claude) **Date:** 2026-12-22
**Focus:** one section per sub-sprint (see `sprint-15.md`). Based on vendors' help pages and public comparisons, not hands-on trials.

## 15.1 Words into workflows

|                               | What they do                                                                                                                                                          | Gap we can close                                                                            |
| ----------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------- |
| **monday.com**                | AI workflow builder: describe a process, click "Build workflow"; Sidekick chat helps change it; suggests running it once before publishing. Pro and Enterprise plans. | Same idea, on every plan we sell, and drafts are always tested and switched on by a person. |
| **Zoho (Flow, CRM, Creator)** | Zia turns a prompt into a flow template; Zia features need to be switched on by admins and are on paid plans.                                                         | Uses the company's own words, roles and fields, so drafts read like the business.           |
| **Bitrix24**                  | CoPilot turns voice messages into tasks (assignee, deadline, checklist) and can set up pipelines and custom fields.                                                   | Voice into a _process_, not only one task.                                                  |
| **Odoo**                      | Studio automation rules are built by hand with triggers and domain filters; drafting from words comes from third-party apps.                                          | Built in, no developer mode.                                                                |

## 15.2 Voice notes, including WhatsApp

|              | What they do                                 | Gap we can close                                                                                              |
| ------------ | -------------------------------------------- | ------------------------------------------------------------------------------------------------------------- |
| **Bitrix24** | Voice messages in its own chat become tasks. | The owner's WhatsApp voice note ("from now on, when…") becomes a workflow draft with one button in the inbox. |
| **Others**   | Typed prompts only.                          | Record in the browser or upload a voice note.                                                                 |

## 15.3 Review before it runs

|          | What they do                                                      | Gap we can close                                                                                                                          |
| -------- | ----------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------- |
| **Most** | Generated automations can be saved and switched on straight away. | A draft always opens in the builder beside the words it came from: check, test with a sample job, then switch on. Group rules still hold. |

## 15.4 Custom forms and fields

|                                 | What they do                                               | Gap we can close                                                                                                |
| ------------------------------- | ---------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------- |
| **Bitrix24, Odoo Studio, Zoho** | Rich custom fields, often per module and set up by admins. | Per job type, nine plain kinds; the same fields show on forms and in workflow conditions, with amounts in rand. |

## 15.5 Company wording

|                | What they do            | Gap we can close                                                                                                                 |
| -------------- | ----------------------- | -------------------------------------------------------------------------------------------------------------------------------- |
| **monday.com** | Rename items per board. | Words per company in a group (ticket in IT, matter in legal), with industry presets. Words show in notifications and drafts too. |

## Recommendations adopted

1. Drafts only; people check, test and switch on (ADR-0011).
2. Show the words beside the draft and allow "ask for a change" in plain words.
3. Send the AI only the owner's words and company vocabulary (POPIA).
4. Fixed short names for fields so renaming never breaks workflows.
5. Industry wording presets as a one-step start.

Sources: monday.com support ("Get started with AI workflows", "AI Workflows: features and capabilities", "The AI workflow builder: FAQs"); Zoho Flow help ("Generate workflows from text") and Creator help (Zia App Builder); Bitrix24 helpdesk (AI audio tasks, CoPilot Agent and custom fields); Odoo documentation ("Automation rules").
