# Sprint 48A: Hosting safeguards and copying a set-up to production

- **Goal:** Real personal information only where POPIA's safeguards are confirmed, and each company's production set-up copied from staging.
- **Status:** Done. Decision: [ADR-0139](../adr/0139-hosting-safeguards-and-copying-a-setup.md). Previews: [previews/sprint-48a](previews/sprint-48a/).

## Leader review

| Leader                            | What they do                                                              | Their gap                                                                                         | What we built                                                                                   |
| --------------------------------- | ------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------- |
| HubSpot (standard sandbox)        | Deploys tested sandbox assets to production, up to 300 changes at a time  | Only new assets deploy; some settings are redone by hand; a started deployment can't be cancelled | One file holds the whole set-up; every item is shown and matched first; nothing personal inside |
| Zoho CRM (sandbox change sets)    | Deploys configuration changes completely or partly; records aren't copied | A configuration assigned to a developer can't be deployed; sandboxes are per product              | Works across every module and between any two workspaces                                        |
| monday.com (Cross Account Copier) | An admin copies a folder of boards and dashboards to another account      | No direct workspace transfer; no copying between US and EU data centres                           | Moves between workspaces in any cell                                                            |
| All three                         | Hosting and privacy settings are a separate admin topic                   | Nothing stops real data going where safeguards aren't confirmed                                   | HQ confirms each POPIA safeguard with evidence before a workspace takes real information        |

Details in the [competitor review](competitor-reviews/sprint-48a-safeguards-and-setup-copy.md).

## Built

- **Hosting safeguards per cell (HQ → Cells):**
  - Each cell shows "Ready for real information" or "Sample information only", with a checklist.
  - Every cell needs an operator agreement, encryption at rest, a breach plan and an information officer. A cell outside South Africa also needs a written cross-border basis, and customers told where their information is kept.
  - Each item is confirmed with a note of the evidence, and can be taken back. Both are audited.
- **Way to real use (HQ → Customer):**
  - The stages are Setting up (sample information), Ready (real information can be imported) and Live.
  - Moving forward is refused until the cell's safeguards are all confirmed, and the refusal says what is still missing.
  - The stage reaches the cell by a signed call.
- **Sign-ups only to safeguarded cells:** placement skips cells without every safeguard once `UWH_REQUIRE_SAFEGUARDS` is on, which happens at launch.
- **Settings → Copy set-up:**
  - Download how the workspace is set up: colours, words, modules, job types, checklists, workflows, routing, time targets and working hours.
  - In another workspace, choose the file and see every item. Companies are matched by name, and you can change a match or leave a company out.
  - Workflows and routing arrive switched off. Applying twice adds nothing twice.
  - People, inboxes, contact details, clients, messages and files are never in the file. A named person in a workflow becomes "the job's owner", and the preview says so.

## Verified

- **Safeguards:**
  - Six items for Frankfurt, four for Johannesburg.
  - "Ready" is refused with the list of what's missing, and the cell isn't called.
  - After all six are confirmed, a signed call reaches the cell and the stage is recorded and audited.
  - Taking one back closes the gate again.
  - Support staff can see the list but not confirm; a note of the evidence is required.
- **Placement:** with the rule on, a fuller safeguarded cell takes sign-ups ahead of an emptier one that isn't safeguarded.
- **Stage in the cell:** signed calls only. Existing workspaces stay live; another workspace is unaffected.
- **Copy set-up:**
  - The file has no user ids, emails, company ids or inboxes.
  - Copied into a second workspace: modules on, job types, checklists without who does them, the workflow as a draft with the job's owner and the mapped company, the routing rule off without inboxes, and the time target with "owner" in place of the person.
  - Staging is untouched, and applying a second time adds nothing.
  - Refused: a changed file, another workspace's company, and a company owner who isn't a group owner or admin.
- **Checks:**

  | Check                                 | Result              |
  | ------------------------------------- | ------------------- |
  | API tests                             | 1055 of 1055 passed |
  | PHPStan level 8                       | 0 errors            |
  | Turbo build, typecheck, lint and test | 28 of 28            |
  | Formatting                            | Passed              |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **For Muzi:** download from staging, choose the file in production, check and copy, with nothing to retype.
- **For HQ:** one look per cell says whether real information may go there, and why.

## Planned

- **Sign the agreements and confirm each safeguard with its evidence** (business action, before 48B imports real data).
- **Run Copy set-up for the three companies** once production is up.
