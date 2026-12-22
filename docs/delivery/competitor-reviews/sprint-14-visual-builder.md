# Competitor review: visual workflow builder

**Sprint:** 14 **Reviewer:** CTO/architect (Claude) **Date:** 2026-12-22
**Focus:** one section per sub-sprint (see `sprint-14.md`). Based on vendors' help pages and public comparisons, not hands-on trials.

## 14.1 Canvas and palette

|                                 | What they do                                                         | Gap we can close                                                                       |
| ------------------------------- | -------------------------------------------------------------------- | -------------------------------------------------------------------------------------- |
| **Zoho Blueprint**              | Drag states and transitions; strong but tied to one module's fields. | One canvas for the whole job's journey across modules (approvals, messages, handover). |
| **monday.com Workflow Builder** | Visual, recipe-based.                                                | Branches with labelled arrows, waits and group rules.                                  |
| **Odoo Studio**                 | Visual editing of apps; automation often needs code.                 | No code for the common cases.                                                          |

## 14.2 Settings and plain-English summary

|          | What they do                          | Gap we can close                                                        |
| -------- | ------------------------------------- | ----------------------------------------------------------------------- |
| **Most** | Technical labels (fields, operators). | Every step and every workflow described in a sentence anyone can check. |

## 14.3 Undo and versions

|          | What they do                                     | Gap we can close                                                         |
| -------- | ------------------------------------------------ | ------------------------------------------------------------------------ |
| **Most** | Changes apply when saved; history in audit logs. | Undo/redo while building; every switched-on version kept and restorable. |

## 14.4 Admins switch on; staff suggest

|          | What they do                                  | Gap we can close                                                                 |
| -------- | --------------------------------------------- | -------------------------------------------------------------------------------- |
| **Most** | Only admins can edit; staff can't contribute. | Staff draw their idea and send it as a suggestion; admins accept into the draft. |

## 14.5 Locked group rules

|          | What they do                                     | Gap we can close                                                                              |
| -------- | ------------------------------------------------ | --------------------------------------------------------------------------------------------- |
| **Most** | Multi-company setups copy processes per company. | Group admins lock rule steps inside company workflows; companies can't remove or bypass them. |

## Recommendations taken into the build

- One definition for engine and canvas.
- Accessible alternatives to dragging (click to add, link fields).
- Suggestions instead of locked-out staff.
- Group rules enforced on the server.
