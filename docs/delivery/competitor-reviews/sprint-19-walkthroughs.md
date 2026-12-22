# Competitor review: acceptance walkthroughs

**Sprint:** 19 **Reviewer:** CTO/architect (Claude) **Date:** 2026-12-22
**Focus:** one section per sub-sprint (see `sprint-19.md`). Based on the products' public help and implementer guides, not hands-on trials.

## 19.1 Walkthrough scripts

|                               | What they do                                                                                                               | Gap we can close                                                                                                                       |
| ----------------------------- | -------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| **Odoo (partners), NetSuite** | Testing before go-live is run by implementation partners, with written scripts per department, sign-off and defect triage. | Scripts are part of the product's delivery and rehearsed automatically first, so walkthroughs find confusion rather than broken steps. |
| **Zoho, monday.com**          | Templates and onboarding calls; acceptance is left to the customer.                                                        | A ready-made acceptance workspace with sample people and a script per company, including field staff on phones.                        |

## 19.2 Approval rules in real use

|                    | What they do                                                                                                                                                           | Gap we can close                                                                                                                   |
| ------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------- |
| **Zoho Books**     | Up to 10 levels in a fixed order; a setting decides whether approvers may approve their own transactions; admins can use "Final Approve" to skip the remaining levels. | When the same person would be asked twice in a row, they answer once, recorded on both steps (ADR-0034). No admin override needed. |
| **Odoo, Bitrix24** | Multi-step approvals through workflow designers (Bitrix24 also lets people approve several requests at once on the phone).                                             | Same result with plain rules; approving several at once on the phone is a candidate for Sprint 20 learnings.                       |

## 19.3 Field staff on the phone

|              | What they do                                                                                                        | Gap we can close                                                                                                     |
| ------------ | ------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- |
| **Bitrix24** | The mobile app has light, dark or system themes, and most web tools; feedback goes through support or the helpdesk. | Light/dark saved to the account so phone and web match; ideas and issues raised from the phone go to the same board. |
| **Odoo**     | Mobile follows the web app; feedback is via the partner.                                                            | Feedback is built in, with votes and replies, and reaches HQ without names.                                          |

## 19.4 Fast fixes and speed

|          | What they do                                                                                          | Gap we can close                                                                                              |
| -------- | ----------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------- |
| **Most** | Performance testing before go-live is usually a one-off by the implementer (report and sync timings). | Query counts per screen held in CI, so a list can't slow down as data grows (now including requests to sort). |
