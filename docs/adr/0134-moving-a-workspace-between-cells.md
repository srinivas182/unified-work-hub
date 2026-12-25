# ADR-0134: Moving a workspace between cells

- **Status:** Accepted
- **Date:** 2026-12-26
- **Sprint:** 47A-2
- **Builds on:**
  - ADR-0002 (cells);
  - ADR-0015 (signed calls between the control plane and cells);
  - ADR-0016 (edge routing);
  - ADR-0083 (restoring one group: table order, forced row-level security);
  - ADR-0133 (cells on demand).

## Context

An enterprise customer needs to get into its new cell, and HQ needs to rebalance shared cells. Leaders move data between regions with downtime: Atlassian's data residency moves can take an app offline for up to 24 hours; monday.com needs a new account.

## Decision

1. **HQ starts a move** from the customer's page ("Where it lives"), to a live shared cell that takes new sign-ups or the customer's own cell. Or, when building an enterprise cell, "Move them in as soon as it's ready" starts it on `CellReady`. Only admins and owners (`cells.manage`). One open move per workspace (partial unique index).
2. **The control plane runs it as one queued job, in five steps:**
   1. **export:** the old cell sets the group's `move_state` to `moving` and writes an archive: every row with the group's `group_id` (GroupRestore's order), the group and its people, and their sign-in records (passkeys, social accounts, known devices, push tokens), gzipped, with its SHA-256 and row counts;
   2. **carry:** the control plane fetches the archive with a signed call and checks the fingerprint;
   3. **import:** the new cell refuses if the workspace already has rows there, loads the archive in one transaction (forced row-level security lifted and forced again before commit), then re-exports and checks every table's count;
   4. **switch:** the directory points the group at the new cell, and every address is republished to the edge;
   5. **clear:** the old cell removes everything except the group and its addresses, marked `moved`; a daily job removes those and the archive after 7 days.
3. **While moving, the workspace is read-only,** not offline: reading works; changes get `503 workspace-moving` with `Retry-After`. Requests that still reach the old cell after the switch get `503 workspace-moved` ("please reload").
4. **Anything that fails before the switch calls the move off** on both cells: the new cell discards what arrived; the old cell unfreezes and deletes the archive. HQ sees which step stopped and why (for example, sign-in details that clash with accounts already in the new cell). After the switch the move counts as done; if clearing fails, the 7-day purge clears it.
5. **History moves with the workspace.** The audit log and signing trail are append-only; their guard triggers are switched off inside the move's own transaction only, and switched back on before it commits.
6. **Sessions may not survive.** Sign-in tokens held outside the group's rows stay behind, so some people sign in again once.

## Consequences

- Moving a workspace is one form and a confirmation; nobody copies databases by hand.
- The archive is carried in one request, which suits workspaces of the size we expect in v1; very large workspaces will need streaming in chunks (planned).
- For the seconds between import and switch, both cells hold the workspace; background work on the new copy waits for the switch only by timing. We accept that window.
