# ADR-0045: The sales board, and how modules publish their actions

- **Status:** Accepted
- **Date:** 2026-12-22
- **Sprint:** 21C

## Context

Companies need to track deals from enquiry to won, and see what is likely to close. The sprint plan also says that from Sprint 21 every module publishes its actions in one standard form, so the My Buddy assistant (Sprint 47B) can act for people.

## Decision

1. **New `Sales` module, with one board per company.**
   - **Stages** (`sales_stages`, company-scoped row-level security). Each stage holds:
     - a chance of winning (percent);
     - how many quiet days count as stuck;
     - after how many days to remind the deal's owner.
   - **Starter board:** every company starts with New enquiry, Visit or call booked, Quote sent, Deciding, Won and Lost, so the board works on day one.
   - **Changing stages:** owners rename, add and reorder the open stages in a sentence editor. Won and Lost always stay last. A stage that still has deals can't be removed.
2. **Deals** (`sales_deals`):
   - **Fields:** a title, a value in minor units with currency, an optional client, an owner and an expected close date.
   - **Closing:** moving a deal to Won or Lost closes it. Lost asks for a reason (optional).
   - **Stuck deals:** a deal quiet for longer than its stage allows is "stuck" and glows on the board.
   - **The board shows** each stage's total and weighted total (value × chance), and a summary: open value, likely to close, stuck count and value won in 30 days.
3. **Follow-ups:**
   - `sales_reminders_due` holds only ids and times, with no row-level security, so the scheduler (`sales:follow-ups`, every 15 minutes) knows which workspaces to wake.
   - Each workspace's job then runs inside its own tenant context.
   - It reminds the owner once per stage, by email and phone. The push message never names the client.
4. **Deals appear on the client's page** through `ClientTimelineSource` (ADR-0044).
5. **Module actions:**
   - `module.json` gains an `actions` list. Each action has:
     - a key (`module.verb-noun`);
     - a plain-language label;
     - the API route name it runs;
     - the permission it needs.
   - Actions run with the person's own permissions.
   - A test checks that every action points at a real route.
   - Sales and Clients publish theirs; every module from now on does the same.

## Consequences

- 21D adds leads from the inbox and WhatsApp follow-ups to this board. Sprint 22 turns won deals into quotes.
- One board per company for now; several boards per company (by product or team) can be added later.
