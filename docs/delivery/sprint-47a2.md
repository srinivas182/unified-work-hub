# Sprint 47A-2: Move a workspace between cells

- **Goal:** Move a group between cells without downtime, and move an enterprise customer into its own cell.
- **Status:** Done.
  - Decision: [ADR-0134](../adr/0134-moving-a-workspace-between-cells.md).
  - Previews: [previews/sprint-47a2](previews/sprint-47a2/).

## Leader review

| Leader     | What they do                                                                         | Their gap                                                                | What we built                                                                                  |
| ---------- | ------------------------------------------------------------------------------------ | ------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------- |
| Atlassian  | Data residency move scheduled from Administration; row counts and checksums compared | The app is offline for up to 24 hours; a started move can't be cancelled | Read-only, not offline; a fingerprint and every table counted; any failure calls it off safely |
| monday.com | One data region per account (US, EU, Australia)                                      | Changing region means a new account                                      | Move from the customer's page, or automatically when their own cell is ready                   |
| Slack      | Data residency through sales                                                         | Existing data stays in the US unless sales migrates it                   | No sales call: HQ moves it, and sees every step                                                |

Details in the [competitor review](competitor-reviews/sprint-47a2-moving-workspaces.md).

## Built

- **HQ → customer → Where it lives:** the cell it's in, the latest move with its five steps (and why it stopped, if it did), and "Move to" with a plain confirmation of what people will notice.
- **New enterprise cell:** "Move them in as soon as it's ready", on by default when a customer is chosen.
- **Control plane:** queued move job (export, carry, import, switch, clear), one open move per workspace, every address republished to the edge, audited.
- **Cells:** freeze to read-only, archive with fingerprint and counts, import in one transaction with every table checked, clear the old copy (kept for 7 days to tell stale visitors to reload), call off cleanly.
- **Workspace:** while moving, changes get "Your workspace is moving" with a retry time; after moving, a stale request gets "please reload".

## Verified

- **End to end on a cell:** export freezes the workspace (reads work, changes refused); the archive matches its fingerprint; the workspace is removed and imported again with every table's count the same; it's back to normal; the old copy keeps only what tells visitors to reload; another workspace is untouched throughout.
- **Refusals:** a damaged archive, importing twice, unsigned calls, a workspace that isn't in the cell.
- **Called off:** the old cell unfreezes with everything intact and the archive deleted.
- **Control plane:** the steps run in order; the directory and both addresses switch; a failed import discards on the new cell and unfreezes the old one, the workspace stays put, HQ shows the step that stopped; it can be tried again.
- **Move in when ready:** a ready cell with a customer and the box ticked moves them in.
- **Access:** support staff can see moves but not start them; another customer's cell isn't offered.
- **Checks:**

  | Check                                 | Result              |
  | ------------------------------------- | ------------------- |
  | API tests                             | 1031 of 1031 passed |
  | PHPStan level 8                       | 0 errors            |
  | Turbo build, typecheck, lint and test | 28 of 28            |
  | Formatting                            | Passed              |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **For HQ:** choose a cell, read one paragraph, press Move now; the page shows each step.
- **For the customer's people:** they keep reading their work while it moves; the message says what's happening and when to try again.

## Planned, not in this sprint

- **Streaming very large workspaces in chunks**, and copying their files between storage buckets.
- **Scheduling a move** for a quiet time.

## Still to come in Sprint 47

- **47A-3:** multi-cell scale test and ISO 27001 readiness review.
