# ADR-0020: Permission engine, guests, hidden fields and the audit log

- **Status:** Accepted
- **Accepted:** 2026-12-22 by product owner (standing approval for Sprints 5–10)
- **Date:** 2026-12-22
- **Deciders:** Product owner, CTO/architect

## Context

Sprint 5 must make sure everyone sees exactly what they should:

- a technician sees only Ekasi's work;
- a guest sees only their own job;
- salaries and contact details are hidden from people who shouldn't see them;
- every change is in an audit log.

Sprint 4 used two interim gates (`manage-group`, `manage-company`) based on role names. They had to be replaced before more modules arrive.

The competitor review ([sprint-05-roles-audit](../delivery/competitor-reviews/sprint-05-roles-audit.md)) found:

- custom roles and field-level permissions are usually locked to top plans;
- permissions are often set per app with confusing overlaps (Bitrix24 warns about conflicts; Odoo warns that global rules can remove all access);
- guests usually get whole boards rather than single records;
- audit logs are Enterprise-only and admin-only.

## Decision

**Permissions**

- Every permission is `module.resource.action`, declared in the module's `module.json` with:
  - a plain-language label;
  - a scope: `group` (group-wide) or `company`;
  - a `sensitive` flag.
- Constants mirror them (`App\Modules\{Module}\Permissions`), and a test keeps the two in step.

**Roles**

- 16 built-in roles live in `Identity/Roles/system-roles.json`, as data:
  - 5 group-level roles (owner, admin, finance, coordinator, executive);
  - 8 company-level roles (owner, admin, supervisor, job lead, staff, finance, HR, auditor);
  - 3 free guest roles (client, supplier, contributor).
- Each module's `role_defaults` says which of its permissions each built-in role gets. A new module therefore gives existing roles sensible access without anyone editing a role. The group owner always has every permission.
- **Custom roles** (table `roles`) start from a built-in role (`base`), which sets their level and ceiling:
  - group roles: anything;
  - company roles: company-scoped permissions only;
  - guest roles: only what some built-in guest role has.
- A custom role is group-wide (`company_id` null) or for one company.
- Every role change applies on the next request, because there is no cached role copy per person.
- Memberships keep a system role key, or `custom` with `role_id`.

**Engine**

- `PermissionResolver` turns memberships into `EffectivePermissions` once per request (a scoped binding):
  - group-scoped permissions come only from a group-level role;
  - company permissions from a group-level role apply everywhere;
  - company roles apply in their company.
- Laravel's gate answers every declared permission through `Gate::before`. A company the person can't see is always denied.
- Modules ask `Gate::allows('organisation.company.manage', $companyId)` or the published `Identity\Contracts\Access` (for lists across companies). They never read memberships.
- `/me` returns the person's permissions so screens can hide what they can't use. The API still checks every call.
- **Guard rails** (`RoleAssignment`, `RoleService`, `PeopleService`):
  - nobody gives or creates more than they hold (`covers`);
  - only owners make owners, and invitations never do;
  - group-wide roles need a group-level giver;
  - you can't change your own role or remove yourself;
  - a group keeps at least one owner;
  - a role in use can't be deleted.

**Guests (record-level sharing)**

- `access_grants` records one record shared with one person, with an optional expiry. Modules use the published `Identity\Contracts\AccessGrants`.
- The tenant context carries `guestCompanyIds` and `grantIds`, mirrored into `app.guest_company_ids` and `app.grant_ids`.
- Two layers enforce sharing:
  - `Rls::guestAware($table, $grantColumn)` adds a restrictive policy: in a company where the person is a guest, a row is visible only if its id (or parent id) was granted;
  - models set `$guestGrantColumn` for the matching application scope.
- Someone who is a guest in one company and staff in another is limited only where they are a guest. Group-level members are never guests.
- Jobs (Sprint 7) are the first real user. Until then a test fixture table proves the behaviour.
- Grant ids travel in a session setting. If a guest ever has thousands of grants, we switch the policy to an indexed `EXISTS` on `access_grants` (noted for Sprint 7 load tests).

**Hidden fields**

- A field is tied to a `sensitive` permission. Today that is `identity.person.view-contact` (email and cell number); payroll adds salaries the same way.
- Presenters leave the value out and list it in `hidden_fields`, so screens show "Hidden" instead of a blank.

**Audit log v1** (threat model T9)

- `Audit` module with a published `Contracts\AuditTrail::record()`, called inside the same transaction as the change.
- Each event records the actor (id and a copy of their name), action, subject, company (null for group-wide events), before/after, IP address, device and time.
- Values under keys such as password, token, secret and code are replaced with `[hidden]`.
- **Append-only:** the app role has no UPDATE, DELETE or TRUNCATE privilege on `audit_events`, and a trigger refuses changes for every role. Removal happens only through `audit_prune()` (SECURITY DEFINER), which keeps each group's retention: 90 days to 7 years, default 1 year.
- A daily `audit:prune` command runs the pruning.
- **Who sees it:**
  - people with `audit.event.view` see events for those companies;
  - group-wide events (sign-ins, group settings) need it from a group-level role;
  - one group never sees another's events (RLS).
- **Wrong passwords** are recorded only for real members, and only after the response is sent, so the sign-in form's timing still reveals nothing (CLAUDE.md).

**Other Sprint 5 items**

- **Two-step grace period:** 0–30 days (default 7), counted from when the rule was switched on or the person joined, whichever is later. After it, sessions are limited to set-up. Screens show a reminder with the days left.
- **Invite links** (company roles only):
  - expire after 1–90 days;
  - optional use limit and email domain;
  - everyone who joins waits for an admin's approval;
  - the link is shown once.
- **Bulk invites:** up to 100 rows. Each row succeeds or fails on its own, and duplicates and bad rows are reported.

## Consequences

- Modules declare permissions, defaults and audit labels in data. Customer-specific access is configuration, not code (ADR-0008).
- The Sprint 4 `Abilities` gates and `Membership::CAN_INVITE`/`INVITABLE`/`GROUP_LEVEL` are gone.
- IP addresses are now stored, in audit events only, for as long as the event is kept. [POPIA](../security/popia.md) is updated.
- Pruning runs as the owner role. `audit_events` and `audit_settings` use `NO FORCE` row-level security so the owner can prune across groups. The app role is still bound by RLS and has no delete privilege.
- Approving people who use invite links is a manual step until branded emails (Sprint 8) can confirm email ownership. After that, domain-matched links may auto-approve.
