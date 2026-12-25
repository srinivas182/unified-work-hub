# Sprint 40A: Items, places and stock movements

- **Goal:** Know what you have, where it is, and what it's worth.
- **Status:** Done. Decision: [ADR-0112](../adr/0112-stock-items-places-movements.md). Previews: [previews/sprint-40a](previews/sprint-40a/).

## Leader review

| Leader              | What they do                                | Their gap                                               | What we built                                                    |
| ------------------- | ------------------------------------------- | ------------------------------------------------------- | ---------------------------------------------------------------- |
| Sortly              | Items, folders, scanning, low-stock alerts. | Apart from jobs, purchasing and the books.              | Real places with their own levels, average cost and stock value. |
| Zoho Inventory      | Reorder points, warehouses, transfers.      | Vans aren't first-class; auto-orders need an extension. | Vans are places; low shows at once.                              |
| simPRO, Fieldmotion | Van stock, stocktakes, parts on jobs.       | Heavy to set up.                                        | Two-step setup, blind counts, plain words.                       |

Details in the [competitor review](competitor-reviews/sprint-40a-stock.md).

## Built

- **The Stock module:**
  - items with code, barcode, unit and group;
  - places (stores, vans and sites), each with its own "reorder at" and "fill up to" per item;
  - one ledger of movements at weighted average cost.
- **The Stock page:**
  - tiles for items, stock value, running low and below zero;
  - search by name, code or barcode; filter by place; a "Running low" filter;
  - a Places view with each place's value and low count;
  - first-time setup in two steps.
- **Forms:**
  - **Receive:** scan or type to add lines, with cost each and a running value.
  - **Move:** shows what's at the source, and warns when you take more than is recorded.
  - **Count:** live differences, a blind-count option, and counting one shelf at a time.
  - **Add item, add place.**
- **The item page:** where the item is, each place's levels, and a history with who, when and how many were left; corrections need a reason.

## Verified

- **Average cost:** 10 boxes at R1 800 plus 5 at R2 100 come to R1 900 each, worth R28 500 in total.
- **Moving and van levels:** 2 boxes moved to a van whose "reorder at" is 2 shows the van as low; the store and van each list their value.
- **Counting:** a count finding 18 bags instead of 20 records −2, worth −R190.
- **Permissions and isolation:**
  - only managers correct stock, and always with a reason;
  - staff can see but not receive;
  - other companies and groups see nothing.
- **Checks:**

  | Check                                 | Result            |
  | ------------------------------------- | ----------------- |
  | API tests                             | 913 of 913 passed |
  | PHPStan level 8                       | 0 errors          |
  | Web tests (stock)                     | 3 of 3 passed     |
  | Turbo build, typecheck, lint and test | 28 of 28          |
  | Formatting                            | Passed            |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

## Still to come in Sprint 40

- **40B:** reorder alerts that draft a purchase request for the preferred supplier, and deliveries on a purchase order going straight into stock.
- **40C:** parts used on a job, from the phone, taken off the van and costed to the job.
