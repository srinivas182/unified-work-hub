# Competitor review: acceptance preparation

**Sprint:** 18 **Reviewer:** CTO/architect (Claude) **Date:** 2026-12-22
**Focus:** one section per sub-sprint (see `sprint-18.md`). Based on our knowledge of the products' public help, not hands-on trials.

## 18.1 Industry pack for IT services

|                      | What they do                                                          | Gap we can close                                                                                                     |
| -------------------- | --------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- |
| **Zoho, monday.com** | Generic templates (help desk, projects); IT shops assemble their own. | One pack that knows tickets, contracts, call-outs and quotes, plus routing between an IT company and an app company. |
| **Odoo**             | Helpdesk and Field Service apps; industry packages need Enterprise.   | Same depth on every plan, readable by owners.                                                                        |

## 18.2 Group rules and limits

|          | What they do                                                              | Gap we can close                                                         |
| -------- | ------------------------------------------------------------------------- | ------------------------------------------------------------------------ |
| **Most** | Approval rules per account; multi-company groups share or duplicate them. | Group limits that apply in every company, with company rules underneath. |

## 18.3 Imports

|                                      | What they do                                                                 | Gap we can close                                                                                                                  |
| ------------------------------------ | ---------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------- |
| **Odoo, Zoho, Bitrix24, monday.com** | Spreadsheet import with column mapping; Odoo lets you test the import first. | Check first with a plain result per row ("already a client: the company is added"), no duplicates, one client list for the group. |

## 18.4 Baseline measures

|          | What they do                                                  | Gap we can close                                                |
| -------- | ------------------------------------------------------------- | --------------------------------------------------------------- |
| **Most** | Reports exist, but value is rarely measured against "before". | Agreed measures before the pilot, taken from the app during it. |

## 18.5 Ideas and issues

|          | What they do                                                         | Gap we can close                                                                                        |
| -------- | -------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------- |
| **Most** | Public community forums or separate feedback tools, outside the app. | From any page, with the page recorded; the group votes; HQ answers inside the app; no names sent to HQ. |

## Recommendations adopted

1. Set staging up through the real API, not database seeds.
2. Check-then-add for imports.
3. Feedback inside the app, group-visible ideas, private issues, HQ triage without names.
