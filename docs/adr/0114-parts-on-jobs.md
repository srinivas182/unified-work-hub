# ADR-0114: Parts used on jobs

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 40C

## Context

Sprint 40's done-when is "using parts on a job reduces stock and triggers a reorder at the right level". Technicians use parts from their van, often with no signal. Job costing (Sprint 24C) counted labour and purchases, but not parts from stock.

## Decision

1. **Parts are used through the ledger.**
   - **Using:** `POST stock/jobs/{job}/parts` posts a `used` movement with the job's id, at average cost.
   - **Where from:** the person's own van; if they hold no place, wherever deliveries arrive. Any place can be chosen.
   - **Who and which jobs:** the job must be one the person can see (Work's published `Jobs` contract), and they need `stock.part.use`.
   - **Then:** the usual `StockChanged` event runs the reorder checks from ADR-0113, so the van's float and the company level are checked straight away.
2. **Giving back:** `POST stock/jobs/{job}/parts/return` posts a `returned` movement, never more than the job used of that item. It is serialised on the item row.
3. **Safe to send twice.**
   - The phone sends its own `client_ref`, and a partial unique index on movements makes a resend a no-op.
   - Offline use goes into the phone's existing outbox (ADR-0027) as a `parts` item, sent in order when there's signal.
4. **Job cost:**
   - Stock publishes `JobMaterials::forJobs()`: the cost of parts used, less parts given back, per job.
   - Time's `Costing` adds it as "Parts from stock" to the job's spend and to the budget check.
5. **Barcode scanning on the phone:**
   - `expo-camera` reads EAN, UPC, Code 128 and 39, and QR codes, and matches the barcode or the code against the van's items.
   - Typing a name or code works the same way, and the camera permission asks once.
6. **Below zero is allowed (ADR-0112).** Using more than is recorded warns before saving, and then shows "Count it".

## Consequences

- **Sprint 40's done-when is met.** The test: 2 boxes used from a van with a float of 1 and a fill level of 3 leaves 1. The van opens "take 2", and the company (at 4, order up to 10) opens "buy 6". The job cost shows R3 600 of parts.
- **To come:**
  - parts on quotes and invoices (billing parts to the client) can use the same movements, with the selling price;
  - full offline working for every job form is Sprint 42.
