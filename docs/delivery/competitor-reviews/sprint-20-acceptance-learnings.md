# Competitor review: acceptance learnings

**Sprint:** 20 **Reviewer:** CTO/architect (Claude) **Date:** 2026-12-22
**Focus:** one section per sub-sprint (see `sprint-20.md`). Based on the products' public help and implementer guides, not hands-on trials.

## 20.1 Fix and polish

|                      | What they do                                                                                                    | Gap we can close                                                                              |
| -------------------- | --------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------- |
| **Odoo (partners)**  | Defects found in testing before go-live are triaged by the partner, then fixed in the customer's configuration. | Fixes go into the one product, so every customer gets them; each one is held by a test.       |
| **Zoho, monday.com** | Feedback goes through support tickets and community forums.                                                     | Feedback lands on the idea board from the page or phone it came from, with votes and replies. |

## 20.2 Performance

|          | What they do                                                                                         | Gap we can close                                                                                     |
| -------- | ---------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------- |
| **Most** | Performance is checked before go-live with one-off timing tests (reports, syncs) by the implementer. | Query counts per screen held flat in CI as data grows, and fewer calls from the phone on slow lines. |

## 20.3 Deciding the rest of the build

|                    | What they do                                                         | Gap we can close                                                                                                            |
| ------------------ | -------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------- |
| **Bitrix24, Zoho** | Big release cycles; feature requests ranked through community votes. | Every new module adds its scenario to the acceptance rehearsal, so staging can be walked end to end at any time (ADR-0035). |
