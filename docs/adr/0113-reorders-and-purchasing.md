# ADR-0113: Reorders, and stock in purchasing

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 40B

## Context

Sprint 40 needs reorder alerts and a link to purchasing. The leaders either only notify (Zoho Books), or draft orders through an add-on and a scheduler (Zoho Inventory's Automated Item Reorder). Vans are usually topped up by hand.

## Decision

1. **Reorders are checked on every stock change.**
   - **When:** after every `StockChanged` event (receive, move, use, count, correct, delivery) and whenever a reorder level changes, the items involved are checked straight away. There's no scheduler.
   - **Against:** the item's company-wide "reorder when down to", and each place's own "reorder at".
2. **Two kinds of reorder:**
   - **Buy:** for the company-wide level or a store's level.
   - **Fill:** for a van or site; it's topped up from the store.
   - **How much:** back up to "order up to" or "fill up to", or twice the reorder level if that isn't set; always whole units.
3. **One live reorder per item and place.**
   - The `stock_reorders` table has a partial unique index.
   - Going lower updates the same reorder; going back above the level closes it.
   - **"Not now"** (managers only) hides a reorder until the stock recovers and drops again.
4. **Tell the right people once:**
   - **Buy reorders:** company owners and admins.
   - **Fill reorders:** the van's holder, or the admins if it has none.
   - The message names the items and never includes values (mail and push).
5. **Ask to buy in one tap:**
   - one purchase request per preferred supplier, through Purchasing's published `StockPurchasing` contract;
   - created as the signed-in person, so the usual approval rules and the automatic approval limit apply;
   - prices excluding VAT, at the item's cost.
   - The reorder records the request number, so nobody orders twice.
6. **Purchase lines can name a stock item.**
   - `stock_item_id` is added to request and order lines (expand-only migration). It's carried from request to order and kept when the order is edited.
   - When a delivery arrives, the Stock module listens for `GoodsReceived`. It receives those lines into the place marked "Purchase order deliveries arrive here" (the first store by default), at the order line's price excluding VAT.
   - This happens once per delivery. A problem in stock never stops the delivery being recorded.
7. **Module boundaries:**
   - Stock never reads Purchasing's tables; it uses the contract and the event.
   - Purchasing knows only an opaque `stock_item_id`.

## Consequences

- **The loop is closed:** low stock, a request, approval, the order, the delivery, then stock and the average cost both update.
- **Not yet linked:** lines typed by hand on a purchase order aren't linked to stock. That can come later, with a stock picker in the order editor.
