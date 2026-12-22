# Sprint 21E: Sales numbers you click into, and sales on the phone

- **Goal:** Owners see how sales are going at a glance, and salespeople keep deals up to date from the road without typing.
- **Status:** Done.
- **Done when:** The sales page shows won and lost by month, what is likely to close, who is selling and why deals are lost, each opening the deals behind it; and a salesperson can move a deal and log a visit by voice on the phone.

Competitor review: [sprint-21e](competitor-reviews/sprint-21e-sales-numbers-and-phone.md). Previews: [previews/sprint-21e](previews/sprint-21e/). Builds on [ADR-0045](../adr/0045-sales-board-and-module-actions.md); AI drafts, humans approve ([ADR-0011](../adr/README.md)).

## Leader review (summary)

| Leaders do                                                                                                                                                                                         | Their gap                                                                                                            | We built                                                                                                                                                                        |
| -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Pipedrive Insights: custom dashboards, forecast by close date, win/loss reasons; mobile app offline. HubSpot: forecast on mobile, AI call summaries on paid tiers. Zoho: Zia voice, voice-to-text. | Dashboards you have to build first; AI summaries need call recording and higher tiers; dictated notes stay raw text. | A ready-made numbers view where every bar opens its deals, "My deals" on the phone with quiet ones first, and dictated notes the AI tidies into a note and next step you check. |

## Delivered

- **API:**
  - `GET sales/dashboard`: won and lost by month (6 months), likely to close by expected month (value × stage chance), won and open per person, lost reasons, win rate, average deal and days to win;
  - `GET sales/deals` drill-down by status, month, expected month and owner, with the same visibility rules as the board;
  - `GET sales/mine` for the phone, quiet deals first;
  - `POST sales/notes/tidy` (AI rate limit): tidies a dictated note into a kind, a note and a next step, and saves nothing;
  - actions `sales.show-numbers` and `sales.my-deals` published for My Buddy.
- **Web:** a Board / Numbers switch on the sales page; tiles, bars and lists all click through to the deals behind them; charts show rands and have a table view.
- **Phone:** "My deals" under More; a deal screen with "Move to" chips, Won/Lost, and "Log a visit or call" using the keyboard's microphone, "Tidy it up" and Save.

## Verified

- **API:** Sales tests (15), including the numbers for a known set of deals, people seeing only deals they may see, another group's deals never counted, the drill-down matching the bars, the tidy suggestion saving nothing and working without AI.
- **Web:** numbers shown and a bar opening its deals.
- **Phone:** sorting quiet deals first, moving a deal and logging a tidied note.

## Rating (ease of use / against the leaders)

**9 / 9.**

- **Why:** the numbers are there on day one with nothing to set up, every figure opens the deals behind it, and a visit is logged by talking, with the AI's tidy version checked before it saves.
- **Not 10:** no sales targets yet (planned with quotes and invoices in Sprint 22), and voice relies on the phone keyboard's dictation rather than our own recorder.
