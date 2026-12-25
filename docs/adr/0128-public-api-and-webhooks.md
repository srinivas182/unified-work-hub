# ADR-0128: Public API keys and webhooks

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 45B
- **Builds on:** ADR-0019 (one public versioned API), ADR-0057 (signed supplier updates), ADR-0020 (permissions)

## Context

Sprint 45's done-when ends with "a partner connects through the public API". Owners want their accounting, booking and field apps to read and create work, and to hear about changes without polling. ADR-0019 settled one versioned API for everyone; this decides how a partner's system signs in, what it may reach, and how it hears about events.

## Decision

1. **The public API is the same `/api/v1`** the web and mobile apps use. There is no second API to keep in step.
2. **API keys, Stripe-style restricted keys:**
   - one company per key;
   - scopes chosen when the key is made;
   - shown once and stored only as a SHA-256 hash, with a `uwh_live_` prefix so secret scanners can find leaked keys;
   - optional expiry (30, 90 or 365 days), an optional list of allowed IP addresses or ranges, and a 300-a-minute limit per key.
3. **A key acts with the permissions of the person who made it,** narrowed to its company and scopes. It can never do more than they can, and it stops when they leave or lose access to the company. Only owners and admins (`developers.api.manage`) make keys. The audit log names the key ("Muzi via API key “Sage sync”").
4. **Scopes are data in each module's `module.json`** (`public_api`: a scope, a plain label and the route names it opens). The `member` middleware refuses any route not listed (`not-in-public-api`) and any route whose scope the key lacks (`missing-scope`). Settings, people, roles and money movement are never listed. In 45B the API opens:
   - jobs: read, and write (create, update, comment);
   - clients: read, and write;
   - invoices and quotes: read only;
   - the key check (`developers/me`) and the OpenAPI file.
5. **The key guard** (`uwh-api-key`) is tried by Sanctum after the web session. It finds the workspace from the address (authentication runs before `tenant`); `tenant` still checks the edge signature, and `member` checks the key belongs to that workspace. Unknown, turned-off and expired keys all answer 401 the same way. Every key request is logged (route, answer, time; no bodies) for 30 days, for the key's activity list.
6. **Webhooks use the supplier-update scheme** (ADR-0057):
   - `Uwh-Signature: t=…,v1=HMAC-SHA256("t.body")`, with the old secret also signing for 24 hours after a new one, and `Uwh-Event-Id` for removing repeats;
   - https only, to public addresses checked again before each send, with no redirects;
   - retries for about a day, and a pause after 20 failures in a row;
   - a test send, a 30-day delivery log and resend;
   - events: `job.created`, `job.status_changed`, `job.closed`, `invoice.issued`, `payment.received`, `quote.accepted`.
7. **Thin events** (POPIA): payloads hold ids, numbers and statuses only. No names, amounts or contact details; the partner fetches those with its key.
8. **A partner OpenAPI file** is generated from the full document (`developers:public-spec`, run by `composer run openapi` and checked in CI). It lists only the operations keys can reach, each with its scope.

## Consequences

- **A partner connects in minutes:** make a key, call `developers/me`, then create jobs and subscribe to events.
- **Opening another part of the API** is a `public_api` entry in that module's manifest plus a test. No middleware changes.
- **Not in 45B (planned):** OAuth apps for a marketplace (ADR-0019's "later"), and write scopes for invoices.
