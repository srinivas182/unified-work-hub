# ADR-0112: Stock: items, places and movements

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 40A

## Context

Sprint 40's goal is "know what you have and where". The companies in the group carry parts in a store and in vans, and use them on jobs. Today that lives in spreadsheets, so nobody knows what a van holds or what stock is worth.

## Decision

1. **A Stock module** (`app/Modules/Stock`) with four tenant tables, each with `group_id`, `company_id`, a global scope and row-level security:
   - `stock_items`: code, name, unit, barcode, group, cost each, selling price, preferred supplier, and a company-wide reorder level;
   - `stock_locations`: places of three kinds (store, van or site), with who holds them;
   - `stock_levels`: how many of each item are in each place, plus that place's own "reorder at" and "fill up to";
   - `stock_movements`: every change, never edited.
2. **One ledger.** Every change goes through `StockLedger::post`:
   - it locks the level row, updates it and writes a movement with the quantity left afterwards;
   - it runs inside the caller's transaction, so two people using the last part at once both count.
     A mistake is put right by another movement, never by editing one.
3. **Quantities and money:**
   - quantities are in thousandths (2.5 m of cable is 2500), so cable, litres and pieces all work;
   - money is in cents, excluding VAT.
4. **Weighted average cost:**
   - a delivery at a new price moves the item's cost each;
   - stock going out, a correction or a count difference is valued at that cost.
   - The cost can be set when an item is added, but not edited later, so valuations stay honest.
5. **Movements:** received, used, returned, moved in and out (paired), corrected (with a reason) and counted.
   - **Counting:** the counted figure replaces the book figure, and only the items filled in change, so a store can be counted a shelf at a time. A blind-count option hides the expected figures.
6. **Below zero is allowed, and flagged.** A technician who uses a part before it was received isn't blocked. The item shows "Count it" until it's put right.
7. **Permissions** (declared in `module.json`):

   | Permission              | Allows                                                         | Default roles       |
   | ----------------------- | -------------------------------------------------------------- | ------------------- |
   | `stock.item.view`       | See stock                                                      | Staff               |
   | `stock.part.use`        | Use parts on jobs                                              | Staff and job leads |
   | `stock.movement.record` | Receive, move and count                                        | Supervisors         |
   | `stock.item.manage`     | Add items and places, set levels and correct stock (sensitive) | Admins              |

   Every write is audited.

8. **Published:** the event `StockChanged`, which drives the reorder checks in 40B and the job link in 40C.

## Consequences

- **Value:** the stock value on screen is the sum of what's on hand at average cost, which is what an accountant expects.
- **To come:**
  - FIFO or batch and serial tracking can be added later as another costing method on the same ledger;
  - the purchasing link (40B) and jobs (40C) only add movement kinds and references.
