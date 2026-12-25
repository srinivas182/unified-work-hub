# Competitor review: Sprint 47A-3, scale test and ISO 27001 readiness

Researched on 26 December 2026, from monday.com's engineering blog on its multi-regional architecture, and ANSI's and Secureframe's summaries of ISO/IEC 27001:2022.

## monday.com (multi-region design)

- **What they do:** one primary region per account; each region serves different customers and private data isn't shared between regions.
- **Their gap:** placement is by region when the account is created; no customer-facing view of capacity.

## ISO/IEC 27001:2022 (the bar leaders certify against)

- **What it asks:** an ISMS (clauses 4 to 10) and a Statement of Applicability over 93 Annex A controls in four themes; 2013 certificates had to move to 2022 by 31 October 2025.
- **The usual gap for young SaaS companies:** strong technical controls, weak written process (policies, risk register, people controls, internal audit).

## What we built and why

- **Cells sized for the design** (2,000 workspaces each, 50 for 100,000), closing at 90%, with new sign-ups sent to the cell with most room and HQ told when to build another.
- **A repeatable scale test** that found and fixed two slow queries at 100,000 workspaces, with the results and the machine recorded.
- **An honest readiness review:** product controls mapped to evidence, and the company-process gaps listed with a path to certification.
