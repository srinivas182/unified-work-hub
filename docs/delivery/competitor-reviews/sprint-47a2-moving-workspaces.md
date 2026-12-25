# Competitor review: Sprint 47A-2, moving a workspace between cells

Researched on 26 December 2026, from Atlassian's data residency documentation and community answers, monday.com's data residency page, and Slack's data residency page.

## Atlassian (data residency move)

- **What they do:** an organisation admin schedules a move from Atlassian Administration, choosing a location and a move window; checks compare row counts and checksums.
- **Their gap:** the app is offline during the move, which can last up to 24 hours depending on data size; a move that has started can't be cancelled.

## monday.com

- **What they do:** accounts live in one data region (US, EU or Australia).
- **Their gap:** changing region means creating a new account through a partner or account manager.

## Slack

- **What they do:** data residency for Business+ and Enterprise, set up through sales.
- **Their gap:** existing data stays in the United States unless the customer asks sales to migrate it.

## What we built and why

- **Read-only, not offline:** people keep looking at their work while it moves.
- **Checked like the leaders:** a fingerprint on the archive and a count of every table after import.
- **Calls itself off safely:** any failure before the switch leaves the workspace exactly where it was, with the reason shown in HQ.
- **No new account, no sales call:** one form in HQ, or automatically when the customer's own cell is ready.
