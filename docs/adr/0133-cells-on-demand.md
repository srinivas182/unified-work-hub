# ADR-0133: Cells on demand (an enterprise cell in one step)

- **Status:** Accepted
- **Date:** 2026-12-26
- **Sprint:** 47A-1
- **Builds on:**
  - ADR-0002 (cells; enterprise customers get a dedicated cell);
  - ADR-0010 (interim hosting on DigitalOcean);
  - ADR-0015 (signed calls between cells and the control plane);
  - ADR-0016 (edge routing from Workers KV);
  - ADR-0043 (platform keys set in HQ).

## Context

Sprint 47's done-when includes "enterprise cell created on demand". Until now a cell was built by hand: Terraform, `kubectl`, then `uwh:cell:register` on the control plane, which printed the shared key. The owner's rule is that nothing needs a manual command.

Leaders offer single-tenant environments (Atlassian Isolated Cloud, generally available in June 2026) through sales, and region choice (monday.com) that can't be changed without a new account.

## Decision

1. **HQ → Cells → New enterprise cell** takes the customer (optional), the region and a size (small, medium, large; matching `infra/terraform/environments/cell`). Only admins and owners (`cells.manage`).
2. **The control plane records the cell first** (`CellFleet::request`):
   - key `za-e<n>`, taken under an advisory lock so two requests can't take the same number;
   - status `provisioning`, closed to new sign-ups, kind `enterprise`, dedicated to the customer;
   - origin `https://<key>.cells.<platform domain>`;
   - a new signing key, and a **ticket** (`cpt_…`, stored as a SHA-256 hash, valid for 4 hours).
3. **GitHub Actions builds it.** HQ calls the GitHub API (`workflow_dispatch` on `cell-provision.yml`) with the token saved in **Platform keys → Cell building**. That group is marked control-plane only: it is never in the feed sent to cells. Provider keys (DigitalOcean, Spaces, Cloudflare, edge key) stay in the repository's Actions secrets.
4. **The pipeline reports each step** to `POST /api/v1/provisioning/cells/{key}/steps` with the ticket: infrastructure, secrets, deploy, migrate, health. A failed step fails the build and spends the ticket.
5. **The signing key is handed over once** (`POST …/secret`, `Cache-Control: no-store`) into the cell's Kubernetes secret. A second call is refused. "Start again" makes a new ticket and a new signing key, so whatever a failed run collected is worthless.
6. **Live only when everything passed:** the health step is accepted only when every other step is done and the key was collected. Then the cell is `active`, the ticket is cleared, `cell:<key>` with its origin is published to Workers KV (the edge reads it when the key isn't in its `CELLS` setting), and `CellReady` is raised (HQ audits it; 47A-2 moves the customer in).
7. **The ticket is visible** in the workflow run's inputs to people with access to the repository's Actions. It is masked in logs, short-lived, cleared when the build ends, and once the key is collected it can only report steps. We accept that.

## Consequences

- An enterprise cell is a form in HQ; nobody runs Terraform, `kubectl` or Artisan by hand.
- The existing `uwh:cell:register` command stays for the first cells and disaster recovery.
- The build depends on GitHub Actions being available; if GitHub can't start it, HQ says so and "Start again" retries.
- The customer's workspace stays where it is until it is moved (47A-2).
