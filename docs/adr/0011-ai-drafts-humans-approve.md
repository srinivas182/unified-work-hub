# ADR-0011: AI drafts, humans approve

- **Status:** Accepted
- **Date:** 2026-12-20
- **Deciders:** Product owner, CTO/architect

## Context

AI powers setup-from-description, chat/voice workflow building, routing suggestions, summaries, triage of feedback and fix proposals. Mistakes could misroute work, change approvals or ship faulty code to many tenants.

## Decision

AI output is always a **draft**. A person with the right permission reviews, tests and applies it:

- Workflows and setups open in the builder; nothing goes live until an admin switches it on.
- Routing suggestions require group-owner approval for rules; low-confidence requests go to triage.
- AI-prepared code fixes are reviewed by a developer and released through the normal cell-by-cell pipeline.
- No customer personal data is used to train models; prompts are minimised and logged per POPIA.

## Alternatives considered

- Fully autonomous changes. Rejected: risk at multi-tenant scale.

## Consequences

- Builder and engine must work fully without AI (manual path always available).
