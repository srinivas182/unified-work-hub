# Sprint 40B: Reorder alerts and purchasing

- **Goal:** Running low starts a purchase, and deliveries go straight into stock.
- **Status:** Done. Decision: [ADR-0113](../adr/0113-reorders-and-purchasing.md). Previews: [previews/sprint-40b](previews/sprint-40b/).

## Leader review

| Leader         | What they do                                     | Their gap                                 | What we built                                             |
| -------------- | ------------------------------------------------ | ----------------------------------------- | --------------------------------------------------------- |
| Zoho Books     | Notifies at the reorder point.                   | You make the order yourself.              | One tap asks to buy, grouped by supplier, with approvals. |
| Zoho Inventory | Replenishment lists; auto-drafts with an add-on. | Add-on and scheduler; vans aren't places. | Checked on every change; vans fill from the store.        |
| Sortly         | Low-stock alerts, POs from inventory.            | No approvals or supplier grouping.        | Grouped, approved, delivered straight into stock.         |

Details in the [competitor review](competitor-reviews/sprint-40b-reorders.md).

## Built

- **Reorders** open, update and close themselves on every stock change. There are two kinds: buy (company-wide or a store) and fill (a van or site, from the store).
- **Notifications:** buyers hear what to buy; a van's holder hears what to take. Each is sent once, and never includes values.
- **The Reorder tab:**
  - things to buy, grouped by usual supplier, with a quantity you can change and an approximate total;
  - "Ask to buy these 2 from Rectron", which says whether the request was approved or is waiting for approval;
  - "Not now" for managers;
  - vans and sites to fill, with what the store holds, and "Fill Van 1 from Main store" opening a filled-in move;
  - what's already been asked for, linked to its request.
- **Purchase lines carry the stock item** from request to order, with a "Stock" or "Restock" chip.
- **Deliveries on the order go into the delivery place** at the order's price, updating the average cost.
- **Each item has a usual supplier**, and each company has a place marked "Purchase order deliveries arrive here".

## Verified

- **Opening and closing:** 3 boxes against a level of 4 opens "Running low" for 7. Going lower updates it to 8 without a second notification. Receiving 5 closes it.
- **The whole loop:**
  - the reorder becomes PR "Restock: Cat6 cable", for Rectron, approved under the limit;
  - the buyer changes the order price to R2 000;
  - the delivery of 7 goes into the main store, and the cost becomes (3 × R1 800 + 7 × R2 000) / 10 = R1 940;
  - the reorder closes.
- **Vans:** a van below its float asks its driver to fill it, and moving stock to the van closes it.
- **"Not now"** stays hidden until stock recovers and drops again. Only managers can use it.
- **Isolation:** other groups see nothing.
- **Checks:**

  | Check                                 | Result            |
  | ------------------------------------- | ----------------- |
  | API tests                             | 919 of 919 passed |
  | PHPStan level 8                       | 0 errors          |
  | Web tests (stock and purchases)       | 18 of 18 passed   |
  | Turbo build, typecheck, lint and test | 28 of 28          |
  | Formatting                            | Passed            |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

## Still to come in Sprint 40

- **40C:** parts used on a job, from the phone, taken off the van, costed to the job, and triggering the reorder.
