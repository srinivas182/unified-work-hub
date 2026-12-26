# Competitor review: Sprint 48A, hosting safeguards and copying a set-up

Researched on 26 December 2026, from HubSpot's, Zoho's and monday.com's help pages.

## HubSpot (standard sandbox, deploy to production)

- **What they do:** a sandbox that copies production's set-up; tested assets are deployed to production, up to 300 changes at a time, by Super Admins.
- **Their gap:** only new assets deploy (edits to copied ones don't), some settings must be redone by hand in production, and a started deployment can't be cancelled.

## Zoho CRM (sandbox change sets)

- **What they do:** a change set lists configuration changes, deployed completely or partly; records aren't copied.
- **Their gap:** a configuration assigned to a developer can't be deployed; sandboxes are per product.

## monday.com (Cross Account Copier, workspace templates)

- **What they do:** an admin copies a folder of boards and dashboards to another account.
- **Their gap:** no direct workspace transfer, and no copying between US and EU data centres.

## What we built and why

- **One file, any workspace, any cell:** the set-up moves between workspaces wherever they are hosted, with every item shown first and nothing personal inside.
- **Safe by default:** workflows and routing arrive switched off; applying twice adds nothing twice.
- **POPIA built in:** HQ sees, cell by cell, whether real information is allowed, and can't open a workspace to it until each safeguard is confirmed with evidence.
