# ADR-0033: Ideas and issues, imports for moving over, and the acceptance workspace

- **Status:** Accepted
- **Accepted:** 2026-12-22 by product owner (standing approval for Sprints 11–20)
- **Date:** 2026-12-22
- **Deciders:** Product owner, CTO/architect

## Context

Sprint 18 prepares acceptance on staging: Muzi's companies modelled end to end, import tools tested with sample data, baseline measures, and "Suggest an idea" and "Report an issue" buttons. The plan (from the start) is that every user can suggest ideas and report issues, triaged by HQ, with rewards later.

## Decision

- **Feedback module (cell):** "Suggest an idea" and "Report an issue" are reachable from the guide on every page, and there is an "Ideas and issues" page. Each item records the page it was raised on.
  - **Ideas** are open to the whole group, which votes on them.
  - **Issues** are seen only by whoever reported them and group admins (`feedback.board.manage`).
  - Group admins set a status (new, planned, being worked on, done, not planned) and reply.
- **HQ triage:** each item is copied to the control plane (`PUT /internal/v1/feedback/{id}`, signed). Only the cell hosting the group may send it.
  - The copy holds the title, details, page, votes and status, never the person's name.
  - HQ sees ideas and issues from every workspace, most votes first, and answers.
  - The answer goes back to the workspace (`PUT /internal/v1/groups/{group}/feedback/{id}` through `Customers::pushFeedback`). Rewards come later.
- **Imports for moving over:**
  - **Clients** come from a CSV with headings Name, Email/Phone/Cell and an optional Company. The first pass only checks and shows what each row will do: added, already known (the company is added), or needs fixing. The second pass adds the good rows. Contacts are normalised and matched, so nobody is duplicated. Limit: 2 000 rows. Only for companies where the person manages clients.
  - **Staff** use the existing bulk invitations (Sprint 5). A CSV upload fills the list with every email address and cell number found in it.
- **Acceptance workspace:** `php artisan uwh:acceptance-workspace` (Identity module command, refuses production).
  - It creates Gatsheni Holdings, Ekasi and Julocode with sample people.
  - It sets them up **through the real API** as the people who would do it, so the data obeys the same validation and permissions as live use: industry packs, group approval limits and time targets, routing proposals approved, the group inbox, clients and jobs.
- **Baseline measures and group rules** are written down as proposals for Muzi to agree (`docs/delivery/acceptance/`).

## POPIA

- Feedback may contain what people type, so HQ receives no names.
- Imports keep only name, email addresses and cell numbers.
- Staging sample people use `.invalid` addresses, so no email reaches anyone.

## Consequences

- Muzi's teams can report what they find in the walkthroughs from the screen they're on, and see the answers.
- Moving over from spreadsheets is checked before anything changes.
- The acceptance set-up exercises the same APIs as the walkthroughs, so a problem shows up before Muzi sees it.
