# ADR-0135: Cell capacity, sign-up placement and the scale test

- **Status:** Accepted
- **Date:** 2026-12-26
- **Sprint:** 47A-3
- **Builds on:**
  - ADR-0002 (cells: about 100,000 groups);
  - ADR-0016 (edge routing from Workers KV);
  - ADR-0133 (cells on demand).

## Context

Sprint 47's done-when is "scale test passed" against the 100,000-group design. Until now every sign-up went to one default cell, nothing stopped a cell filling up, and nobody had timed the control plane with 100,000 workspaces in it.

## Decision

1. **Each shared cell is built for 2,000 workspaces** (`uwh.cells.capacity_groups`): 50 shared cells for 100,000. A cell closes to new sign-ups at 90%.
2. **New sign-ups go to the open shared cell with the most room.** The control plane works it out whenever a workspace appears or a cell goes live, and publishes `signup:cell` to Workers KV; the edge sends `app.<domain>` sign-ups there, and falls back to its default cell.
3. **HQ sees the room left**: each shared cell's fullness, and a warning with "Build another shared cell" when the open cells are nearly full. A cell built without a customer is a shared cell (`za-2`, `za-3`…) and opens to sign-ups when live.
4. **The scale test is a command, `uwh:scale-test`**, kept working by a test in CI. It seeds, in one transaction that it rolls back:
   - on the control plane: 100,000 workspaces over 50 cells, each with an address and a finder entry;
   - in one cell: 2,000 workspaces with 3 companies, an address and 25 audit events each;

   and times the reads that matter (edge lookup, finder, placement, HQ search, directory update; and in the cell, address to workspace and two reads with row-level security on), writing p50, p95 and p99 with the machine to a JSON report.

5. **The pass mark for these database reads is p95 under 10 ms**, apart from the two that don't sit on a request path (placement on a new sign-up, HQ search), which must stay under 50 ms. The API-wide targets (p95 under 500 ms) stay with the k6 load test on staging.

## Consequences

- The first run found two problems at 100,000 workspaces, now fixed with indexes: the finder joined addresses by workspace without an index (p95 7.3 ms, now 0.28 ms), and HQ's "name contains" search read every row (p95 45.7 ms, now 5.6 ms, with trigram indexes).
- The measured numbers are from a 2-CPU development container, not production; they show how the queries grow, not production latency. The same command runs on staging and production hardware before go-live.
