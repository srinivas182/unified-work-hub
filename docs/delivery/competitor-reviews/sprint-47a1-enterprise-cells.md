# Competitor review: Sprint 47A-1, enterprise cell in one step

Researched on 26 December 2026, from Atlassian's Isolated Cloud pages and community announcement, and monday.com's data residency and trust centre pages.

## Atlassian (Isolated Cloud)

- **What they do:** a single-customer environment with its own network, compute, storage and data, managed by Atlassian; generally available on 29 June 2026, alongside Commercial and Government Cloud.
- **Their gap:** arranged through an Atlassian representative; not every app and feature is available there yet.

## monday.com (data regions)

- **What they do:** US, EU and Australia regions; strict EU residency (including sub-processors) for Enterprise accounts.
- **Their gap:** shared, not single-tenant; to change region you create a new account through a partner or account manager.

## What we built and why

- **One form in HQ:** customer, region, size. The pipeline builds, migrates and checks the cell, and HQ shows each step.
- **Same product everywhere:** an enterprise cell runs the same image and release as shared cells (ADR-0002).
- **Moving in is a separate, planned step (47A-2)**, so a customer changes cell without a new account.
