# Sprint 47A-1: Enterprise cell in one step

- **Goal:** An enterprise cell is created on demand, without anyone running a command.
- **Status:** Done.
  - Decision: [ADR-0133](../adr/0133-cells-on-demand.md).
  - Previews: [previews/sprint-47a1](previews/sprint-47a1/).

## Leader review

| Leader     | What they do                                                                                         | Their gap                                                                | What we built                                                                                     |
| ---------- | ---------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------- |
| Atlassian  | Isolated Cloud: one customer's own network, compute, storage and data; generally available June 2026 | Arranged through a representative; not every app or feature is there yet | One form in HQ builds a cell for one customer running the same product and release                |
| monday.com | US, EU and Australia data regions; strict EU residency for Enterprise                                | Shared, not single-tenant; a different region means a new account        | Each step of the build shown live; moving the customer in is its own step (47A-2), no new account |

Details in the [competitor review](competitor-reviews/sprint-47a1-enterprise-cells.md).

## Built

- **HQ → Cells:** every cell with its customers, whether it takes new sign-ups, and for a cell being built a progress bar and five steps in plain words, updated every 15 seconds.
- **New enterprise cell:** pick the customer, the region and a size (each with what it's for, its servers and database). "Start again" on a failed build.
- **Control plane:** the cell is recorded with a key (`za-e1`), a new signing key and a 4-hour ticket; the pipeline reports steps and collects the key once; the cell goes live only when every step passed, and its address is published to the edge.
- **Pipeline:** `cell-provision.yml` runs Terraform (`environments/cell`), creates the database users and Kubernetes secret, deploys the `cell-template` overlay, runs migrations, points `<key>.cells.<domain>` at the load balancer and checks health. CI validates the new Terraform root.
- **Edge:** finds a new cell's origin in Workers KV; provisioning calls go to the control plane.
- **Platform keys → Cell building:** repository and GitHub token, with a Test button; kept on the control plane only.

## Verified

- **Done-when, end to end:** HQ asks for a medium cell for Mzansi Bank → GitHub gets the dispatch with the cell key, size and origin → the pipeline reports each step and collects the key once → the cell goes live, is published to the edge and audited.
- **Refusals:** a wrong ticket, another cell's key, a second key collection, health before the other steps, any call after the cell is live, and a second cell for the same customer.
- **Failure and retry:** a failed step fails the build and spends the ticket; "Start again" gives a new ticket and a new signing key.
- **Waiting for keys:** without the GitHub key the cell waits and HQ says where to add it.
- **Access:** support staff can see cells but not build them; the GitHub token is never sent to cells.
- **Checks:**

  | Check                                 | Result              |
  | ------------------------------------- | ------------------- |
  | API tests                             | 1025 of 1025 passed |
  | PHPStan level 8                       | 0 errors            |
  | Turbo build, typecheck, lint and test | 28 of 28            |
  | Formatting                            | Passed              |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **For HQ:** one form and three choices; the page shows what's happening in plain words and what to do if it fails.
- **For operations:** the same Terraform, image and release as every other cell; secrets stay in Actions secrets.

## Planned, not in this sprint

- **A South African region** when the long-term provider is chosen (ADR-0010).
- **Closing a cell** from HQ.

## Still to come in Sprint 47

- **47A-2:** move a group between cells.
- **47A-3:** multi-cell scale test and ISO 27001 readiness review.
