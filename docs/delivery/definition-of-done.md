# Definition of done

A story or feature is **done** only when all of these are true:

- [ ] Works on web and mobile (where relevant), on a mid-range Android phone.
- [ ] Automated tests written and passing (unit, feature/API; UI where valuable).
- [ ] New list and detail screens added to the query budget test, so their query count stays flat as data grows (Sprint 20).
- [ ] Tenant isolation test added for any new tenant-owned model or endpoint.
- [ ] Roles, permissions and company separation respected (policy tests).
- [ ] Input validated; output encoded; no secrets in code.
- [ ] Security scans pass (SAST, dependencies, secrets).
- [ ] API documented in the OpenAPI spec; shared API client regenerated.
- [ ] Migrations are backward-compatible (expand → migrate → contract).
- [ ] Released behind a feature flag where user-facing.
- [ ] Covered in the in-app guide and help text; empty states and errors written in plain language.
- [ ] Accessible (WCAG 2.2 AA basics: contrast, labels, keyboard).
- [ ] Tried by at least one real target user (ease-of-use test).
- [ ] Reviewed and approved by a second developer.
- [ ] Shown in the sprint demo and accepted by the product owner.

## Sprint is done when

- [ ] All committed stories are done (or explicitly moved, with reason).
- [ ] Competitor review recorded.
- [ ] Ease-of-use test results recorded.
- [ ] Security check completed.
- [ ] Customer feedback reviewed for the next sprint (top ideas and open issues on the idea board).
- [ ] The main scenario of any new module added to the acceptance workspace and its rehearsal (Sprint 20).
- [ ] Demo held; product owner approval recorded.
