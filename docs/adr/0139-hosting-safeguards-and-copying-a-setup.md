# ADR-0139: Hosting safeguards before real information, and copying a set-up to production

- **Status:** Accepted
- **Date:** 2026-12-26
- **Sprint:** 48A
- **Builds on:** ADR-0010 (DigitalOcean for now, and its POPIA consequence); ADR-0015 (cells and the control plane); ADR-0021 (HQ commands to cells); ADR-0008 (workflows and forms are data); ADR-0032 (setup from a description).

## Context

Sprint 48 prepares Gatsheni Holdings, Ekasi iT Solutions and Julocode to go live. ADR-0010 keeps real personal information off DigitalOcean (outside South Africa) until a data processing agreement and documented safeguards are in place, or the cell moves to a South African region. Each company was set up on staging with sample data; production needs the same set-up without retyping it, and without copying anything personal.

## Decision

1. **Hosting safeguards per cell, in HQ.**
   - Every cell has a checklist. All cells need four safeguards:
     - an operator agreement with the hosting provider (POPIA s21);
     - encryption at rest of the database, files and backups (s19);
     - a breach notice plan (s22);
     - a registered information officer (s55).
   - A cell outside South Africa needs two more: a written basis for the cross-border transfer (s72), and customers told in their agreement where their information is kept (s18).
   - Regions inside South Africa are listed in `uwh.cells.in_country_regions`.
   - Owners and admins confirm each item with a note of the evidence. Confirmations can be taken back, and both are written to HQ's audit log.
2. **A workspace's stage: setup, ready, live.**
   - The control plane holds each workspace's stage and pushes it to the cell with a signed call (`PUT /internal/v1/groups/{id}/stage`).
   - Moving to **ready** (real information may be imported) or **live** is refused until every safeguard for the workspace's cell is confirmed. The refusal names what is missing.
   - Existing workspaces start as `live`, so nothing they do today changes.
   - The `WorkspaceStage` contract lets modules ask whether real information is allowed. Sprint 48B's import centre uses it.
3. **Sign-ups only to safeguarded cells, once switched on.** With `UWH_REQUIRE_SAFEGUARDS=true`, placement skips cells that aren't fully safeguarded. This is switched on at launch (Sprint 52).
4. **Copy set-up (Settings → Copy set-up).**
   - The group's owner or admins download a set-up file and add it to another workspace.
   - Modules contribute sections through `App\Support\Setup\SetupSection`, tagged `setup.sections`. There are five today:
     - colours, words and modules;
     - job types and checklists;
     - workflows;
     - routing rules;
     - time targets and working hours.
   - **No personal information in the file:**
     - Company ids become references, and keys that point at people, inboxes or contact details are dropped.
     - A named person in a workflow or escalation becomes "the job's owner". The preview says so.
     - Logos, names, clients, messages and files are never included.
   - **Checked before anything changes:**
     - The file carries a SHA-256 checksum, and is refused if it was changed.
     - The owner sees every item and matches each company by name, or leaves it out.
     - Only this workspace's companies can be chosen.
   - **Safe by default:**
     - Workflows arrive as drafts and routing rules arrive switched off.
     - Items that already exist by name are left alone, so applying a file twice adds nothing twice.
     - The copy runs in one transaction and is audited.

## Consequences

- HQ can see, cell by cell, whether real information is allowed and why.
- The pilot's production workspaces can be set up in minutes from staging, and an owner can share a set-up with another of their workspaces.
- New modules join the copy by adding a section. Sections must keep people out; the test checks for user ids, emails and company ids.
- The safeguards themselves (agreements, the officer's registration) are business actions. HQ records the evidence; it doesn't replace it.
