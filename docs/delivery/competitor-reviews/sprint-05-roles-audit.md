# Competitor review: roles, permissions, guests and audit

**Sprint:** 5 **Reviewer:** CTO/architect (Claude) **Date:** 2026-12-22
**Focus:** one sub-sprint per subject (see `sprint-05.md`). Based on vendors' help pages and community forums, not hands-on trials.

## 5.1 Roles and custom roles

|                | What they do                                                                                                                                                                                                              | Gap we can close                                                                                          |
| -------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------- |
| **Zoho One**   | System roles (organisation owner, admin, app admin) plus custom admin roles in Zoho Directory. Inside each app, roles and _profiles_ are separate ideas. System profiles can't be edited, so you clone them.              | One place for every module's permissions, with plain labels; no separate "role vs profile" idea to learn. |
| **monday.com** | Four fixed account roles (admin, member, viewer, guest). Custom account roles are Enterprise only. A custom role starts from a user type and can't go above it. Board, column and workspace permissions are added on top. | Custom roles on every plan, with the same safe "start from a built-in role, never exceed its level" rule. |
| **Bitrix24**   | Per-section roles (CRM, forms, open channels, sites), each set up separately. When a person has several roles the highest access wins, and the help pages warn about permission conflicts.                                | One role per person per company, applied across every module; a comparison table shows who can do what.   |
| **Odoo**       | Groups (model access) plus record rules plus field groups. Setting them up needs developer mode. Global rules can remove all access by mistake.                                                                           | Built-in roles cover most needs; a custom role is a checklist an owner can manage without a developer.    |

**What we did:**

- 16 built-in roles from the domain model.
- Custom roles for the whole group or one company, built from a built-in role.
- Guard rails: nobody can give more access than they have, only owners make owners, a group always keeps an owner, and a role in use can't be deleted.
- Each module declares role defaults, so new modules extend existing roles.
- A "Compare roles" table.

## 5.2 Guests

|                 | What they do                                                                                                      | Gap we can close                                                                                        |
| --------------- | ----------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------- |
| **monday.com**  | Guests see only the shareable boards they're invited to. How many guests you can have depends on your paid seats. | Share a single job, not a whole board; guests are free.                                                 |
| **Bitrix24**    | Extranet users join workgroups and see what those groups contain.                                                 | Record-level sharing with an expiry date.                                                               |
| **Zoho / Odoo** | Client portals per app (projects, helpdesk, invoices).                                                            | One guest identity across modules; the same sharing mechanism will power jobs, documents and approvals. |

**What we did:**

- Access grants per record, enforced by both the database (RLS) and the app.
- A person can be a guest in one company and staff in another.
- Sharing can expire or be removed.
- Guests can't see people, invitations or the audit log.

## 5.3 Hidden fields

|                | What they do                                                                            | Gap we can close                                                                 |
| -------------- | --------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------- |
| **Zoho**       | Field-level permissions (hide, view or edit) per profile, only on the top CRM editions. | Hidden fields on every plan.                                                     |
| **monday.com** | Column permissions (Pro/Enterprise).                                                    | Hiding is tied to a permission, so it works in lists, exports and the API alike. |
| **Odoo**       | Field `groups` attribute, set in code.                                                  | No code: mark a permission sensitive in data.                                    |

**What we did:**

- Sensitive permissions such as contact details today, and salaries with payroll.
- Hidden values are left out of every API answer, and screens show "Hidden".

## 5.4 Audit log

|                | What they do                                                                                                      | Gap we can close                                                                   |
| -------------- | ----------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------- |
| **monday.com** | Enterprise only, for account admins. Records log-ins, failed log-ins, exports and changes, with an audit log API. | On every plan; company admins and auditors see their own company's events.         |
| **Zoho One**   | Admin audit logs in Directory; activity logs per app.                                                             | One log across modules, with before and after values.                              |
| **Bitrix24**   | Per-entity history and an event log on higher plans.                                                              | Append-only in the database: even a bug in the app can't change or delete history. |

**What we did:**

- One audit log with plain labels, before and after values, IP address and device.
- Append-only, enforced by database privileges and a trigger.
- Each group chooses how long events are kept (90 days to 7 years).
- Wrong passwords are recorded without revealing whether an account exists.

## 5.5 Getting people in

|                | What they do                                                                                  | Gap we can close                                                                                                        |
| -------------- | --------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------- |
| **monday.com** | Invite by email, invite many at once, and allow anyone with an approved email domain to join. | The same, plus WhatsApp sharing for people without company email.                                                       |
| **Bitrix24**   | Invite by email or SMS, and registration links with admin approval.                           | Links limited by time, number of uses and email domain; approval always on until email confirmation arrives (Sprint 8). |
| **Zoho One**   | Add users one by one or import a CSV; enforce MFA with a grace period.                        | Paste up to 100 addresses or numbers; row-by-row results.                                                               |

**What we did:**

- Bulk invites with results per row.
- Invite links that require admin approval.
- A two-step sign-in grace period (0–30 days) with reminders on web and mobile.

## Recommendations carried forward

- **Sprint 7:** jobs use `AccessGrants` and `Rls::guestAware()`, and the first real guest flows ship. Load-test guests with many grants.
- **Sprint 8:** branded emails notify admins of people waiting for approval, and confirm email ownership so domain-matched links can approve automatically.
- **Sprint 6 (HQ):** guest roles don't count towards paid seats; packages use the module permissions to switch features on and off.
- **Later:** audit log export (CSV) and streaming to the customer's security tools (a SIEM).
