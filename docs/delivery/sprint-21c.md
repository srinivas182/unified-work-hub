# Sprint 21C: The sales board

- **Goal:** See every deal, what it's worth and what is likely to close, and never let one go quiet.
- **Status:** Done.
- **Done when:** A deal is added, dragged across the stages, closed as won or lost, and its owner is reminded when it waits too long.

Decisions: [ADR-0045](../adr/0045-sales-board-and-module-actions.md). Competitor review: [sprint-21c](competitor-reviews/sprint-21c-sales-board.md). Previews: [previews/sprint-21c](previews/sprint-21c/).

## Leader review (summary)

| Leaders do                                                                                                                                                                                                | Their gap                                                                                                                                | We built                                                                                                                                                            |
| --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Pipedrive: a visual pipeline, cards with value and owner, "rotting" deals and chance per stage, set in edit screens. HubSpot and Zoho: forecasting and stage rules. monday.com: AI agents for follow-ups. | Settings are hidden, the forecast is a separate report, follow-ups need automations, and deals aren't tied to jobs, WhatsApp or a group. | A day-one board, a forecast at the top, quiet deals that glow, one reminder per stage, stages as sentences, drag or keyboard moves, and deals on the client's page. |

## Delivered

- **API:** Sales module (stages, deals, board with totals and forecast, won and lost with a reason, follow-up scheduler). Deals on the client timeline. `actions` in module.json for Sales and Clients, with a route test.
- **Web:** Sales page (tiles, columns with value and chance bar, cards with client, value, owner and "Quiet N days", Won and Lost drop zones, quick add, deal drawer, "Only my deals"), and the stage editor written as sentences. Deals on the client timeline.

## Verified

- **API:** 462 tests, including:
  - the starter board;
  - totals and forecast;
  - moves, won, and lost with a reason;
  - stuck deals and one reminder per stage;
  - the stage editor refusing to drop a stage with deals;
  - permissions (staff look, leads manage, only admins change stages);
  - isolation between companies and workspaces;
  - every module action pointing at a real route.
- **Web:** 107 tests (rand formatting, local moves, keyboard move, sentence editor).

## Rating (ease of use / against the leaders)

**9 / 9.**

- **Why:** it does Pipedrive's best ideas with the settings in plain sight, and adds group, client and job context.
- **Not 10:** one board per company, and follow-ups are email and push only (WhatsApp comes in 21D).
