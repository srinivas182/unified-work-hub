# Sprint 5: Roles, permissions and audit

- **Weeks:** 9–10
- **Goal:** Make sure everyone sees exactly what they should.
- **Status:** Engineering complete, awaiting review.
- **Done when:** A technician sees only Ekasi's work; a guest sees only their job; every change is in the audit log.

Decisions: [ADR-0020](../adr/0020-permission-engine-guests-and-audit-log.md). Competitor review: [sprint-05-roles-audit](competitor-reviews/sprint-05-roles-audit.md).

## Sub-sprints

| #   | Subject                     | Delivered                                                                                                                                                                                                                                                                                                                                                                    |
| --- | --------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 5.1 | Roles and permission engine | 16 built-in roles as data; custom roles per group or company, built from a built-in role and kept within its level; `module.resource.action` permissions with plain labels in each `module.json`; module role defaults; `Gate::before` engine replacing the Sprint 4 gates; the `Access` contract; `/me` permissions; People (change role, remove, approve) with guard rails |
| 5.2 | Guests                      | `access_grants` plus the `AccessGrants` contract; guest context in session settings; `Rls::guestAware()` and `$guestGrantColumn`; guests limited only where they are guests; expiry and removal                                                                                                                                                                              |
| 5.3 | Hidden fields               | `sensitive` permissions; contact details left out of people and invitations unless allowed, with `hidden_fields`                                                                                                                                                                                                                                                             |
| 5.4 | Audit log v1                | `Audit` module and `AuditTrail` contract; events from Identity and Organisation; append-only (privileges plus trigger); retention 90 days to 7 years with `audit:prune`; company and group visibility; cursor-paged API and screen                                                                                                                                           |
| 5.5 | Getting people in           | Two-step grace period (0–30 days) with reminders on web and mobile; bulk invites (100 rows, row-by-row results); invite links (expiry, use limit, email domain, approval); web pages for People, Roles (with comparison table) and Audit log; Join page                                                                                                                      |

## Verified

- **API:** 201 tests (PostgreSQL, `uwh_app`), PHPStan level 8, Pint. New tests cover:
  - the permission engine: a technician limited to Ekasi, company admins limited to their company, the executive read-only role, `/me` permissions, owner gets new modules, company and guest roles never get group powers, constants match manifests, no giving more than you hold;
  - custom roles: creation and immediate effect, level ceilings, company admins limited to their company, in-use and duplicate rules, cross-company and cross-group isolation;
  - people: hidden contact details, visibility by company, role changes (not your own, not the last owner, same level), removal;
  - guests: only shared records in both the app and RLS, staff unaffected, guest in one company only, expiry and removal, kept out of people and audit, no cross-group grants;
  - audit: before and after values, sign-ins and wrong passwords (only for real accounts), company and group visibility, cross-group isolation, redaction, tamper refusal, retention and pruning, cursor paging;
  - invite links and bulk invites: approval flow, domain limit, use limit, expiry, turning off, company roles only, permission checks, workspace isolation, row-by-row results;
  - the grace period.
- **Web:** 21 tests (permission helper, roles editor and comparison, people approvals and hidden fields, audit paging). **Mobile:** 16 tests. 28 Turbo tasks green.
- **OpenAPI:** exported, and `packages/api-client` regenerated.

## Carried forward

- **Sprint 6:** guest roles are free in HQ packages; the S3 brand disk and Cloudflare secrets (from Sprint 4).
- **Sprint 7:** jobs adopt `AccessGrants` and `Rls::guestAware()`.
- **Sprint 8:** emails telling admins someone is waiting for approval; confirming email ownership for invite links.
