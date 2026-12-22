# Sprint 3: Identity and sign-in

- **Weeks:** 5–6
- **Goal:** Let people create accounts and sign in securely.
- **Status:** Engineering complete, awaiting review. The "done when" flow was run end to end in a browser against a real API and database.
- **Done when:** A new group signs up, invites a colleague, and both sign in with two-step security.

## Decisions (approved 2026-12-21)

| Decision                                                                                                    | Record                                                       |
| ----------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------ |
| Sign-in accounts live in each cell; the control plane only keeps hashed identifiers for "find my workspace" | [ADR-0013](../adr/0013-identity-per-cell.md)                 |
| Web stays signed in with secure cookies; mobile uses 15-minute tokens with rotating refresh tokens          | [ADR-0014](../adr/0014-web-cookie-sessions-mobile-tokens.md) |
| Control plane is a module in `apps/api`, deployed separately (`UWH_ROLE`)                                   | [ADR-0015](../adr/0015-control-plane-in-same-codebase.md)    |
| Cloudflare for SaaS at the edge; cells trust only a signed tenant header                                    | [ADR-0016](../adr/0016-edge-cloudflare-for-saas.md)          |
| Tenant context in session-level database settings (amends ADR-0004)                                         | [ADR-0017](../adr/0017-tenant-context-session-settings.md)   |

## Deliverables

| Deliverable                                                                                                   | Status                                                                                                                                           |
| ------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------ |
| Sign-up creates the person, their group, first company and web address (`{slug}.<platform domain>`)           | Done: verify-first (email link or 6-digit code), handoff to the new address                                                                      |
| Sign-in, sign-out, password reset, email verification; breached-password check; rate limits; new-device email | Done                                                                                                                                             |
| Two-step sign-in (authenticator app + recovery codes); group setting to require it                            | Done: each code works once; 5 tries a minute                                                                                                     |
| Passkey groundwork behind the `passkeys` feature flag                                                         | Done: table, WebAuthn library, registration options. Verifying and signing in with passkeys: later sprint                                        |
| Invite by email, or by cell number with a one-tap WhatsApp share link                                         | Done                                                                                                                                             |
| "Your devices": list and sign out sessions and phones                                                         | Done: phones individually; browsers with "sign out everywhere else"                                                                              |
| Control plane: cells, customer directory, web addresses, workspace finder                                     | Done (no HQ screens yet; `uwh:cell:register` command)                                                                                            |
| Edge: Cloudflare Worker that maps web addresses to cells and signs the tenant header; cells verify it         | Done in code (`apps/edge`); deploys once the Cloudflare account exists                                                                           |
| Web and mobile screens: sign-up, sign-in, two-step, reset, accept invite                                      | Done on web (plus security and people settings). Mobile: workspace picker, sign-in, two-step, two-step set-up, secure token storage with renewal |
| Competitor review: onboarding and first-day setup (carried from Sprint 2)                                     | Done: [review](competitor-reviews/sprint-03-onboarding.md)                                                                                       |

## Design

### Modules

| Module         | Role          | Owns                                                                                                               |
| -------------- | ------------- | ------------------------------------------------------------------------------------------------------------------ |
| `Organisation` | cell          | groups, companies, web addresses (`domains`) — minimal; branding is Sprint 4                                       |
| `Identity`     | cell          | users, memberships, invitations, two-step secrets, recovery codes, known devices, refresh tokens, sign-in handoffs |
| `ControlPlane` | control-plane | cells, directory groups, directory hosts, workspace finder entries                                                 |

Modules talk through published interfaces: `Identity` asks `Organisation` to create a group through `Organisation\Contracts\Organisations`, never by touching its tables.

### Tables that are not tenant-owned

Some cell tables exist before any tenant is known and are not under row-level security. Only their owning module may query them, and an architecture test enforces this.

- `users`: a person can belong to several groups in the cell. Lists of people always go through `memberships`, which is tenant-owned.
- `domains`: the routing table from web address to group, read before the tenant is known.
- `personal_access_tokens`, `refresh_tokens`, `known_devices`, `sign_in_handoffs`, `password_reset_tokens`: belong to a person, not a group.

### How a request finds its tenant

1. Cloudflare resolves the web address to a cell and adds `X-UWH-Tenant` (signed, expires after 5 minutes).
2. The cell looks up the web address in `domains`. In production it also verifies the signature, and that the header's group and web address match.
3. The tenant context is set for the group. After sign-in, it gets the companies where the person has an active membership.

Requests to the shared address (`app.<platform domain>`) have no tenant. Only sign-up and the workspace finder are served there.

### Sign-in flow

`POST /api/v1/auth/sign-in` returns one of:

- `signed_in`
- `two_factor_required`
- `two_factor_setup_required`, when the group requires two-step sign-in and the person hasn't set it up

Web uses the session cookie. Mobile uses `/api/v1/auth/mobile/*` and receives tokens. Both paths share one `SignInService`.

After sign-up on the shared address, the person is handed to their new web address with a single-use handoff code that lasts 2 minutes, so they don't sign in twice.

## Verified

- **API:** 114 Pest tests on PostgreSQL as `uwh_app`, PHPStan level 8 and Pint all clean. Tests include:
  - sign-up (no account enumeration, single-use links, five-strike codes, breached passwords);
  - web and mobile sign-in (same answer for every failure, rate limits);
  - two-step sign-in (code reuse, recovery codes, compulsory set-up);
  - refresh-token rotation and reuse detection, password reset, invitations, passkey flag;
  - signed internal requests (bad signature, replay, stale) and the signed edge header;
  - **cross-tenant tests**: sessions, tokens, invitation links and invitations never cross workspaces, and company-level restrictions inside a group.
- **Edge:** 7 Worker tests. The tenant header matches the API byte for byte (shared test vector).
- **Web:** 12 tests. **Mobile:** 12 tests. Type checks, lint and formatting are clean across the repo (28 Turbo tasks).
- **End to end, in Chrome**, against the real API and PostgreSQL: sign up, confirm by email link, land signed in on `ekasi-it-solutions.uwh.localhost`, invite by cell number (WhatsApp link), set up two-step sign-in, sign out, sign in again with a code.

## Technical decisions made in this sprint

| Decision                                                            | Why                                                                                |
| ------------------------------------------------------------------- | ---------------------------------------------------------------------------------- |
| Verify-first sign-up (nothing created until the email is confirmed) | Stops fake workspaces and never reveals registered addresses                       |
| Sessions and tokens bound to their group                            | A person in two groups can't carry one workspace's session or token into the other |
| Laravel Pennant for feature flags, scoped per group                 | First-party, simple, matches "feature flags for user-facing changes"               |
| Turning two-step sign-in off is `POST /me/two-factor/disable`       | Some proxies drop DELETE bodies, and this needs the password                       |
| Identifier parsing (email or SA cell number) in shared support code | The control plane hashes identifiers exactly as cells parse them                   |
| Local development on `*.uwh.localhost:5173`                         | First-party cookies per workspace without editing hosts files                      |

## Carried forward

- Grace period for compulsory two-step sign-in, plus bulk invite and invite-by-link (from the competitor review) → Sprint 4/5.
- Passkey sign-in (verify and sign in) → later sprint, behind the same flag.
- HQ screens for the control plane (cells, directory) → with the HQ console.
- "Find my workspace" by cell number (needs WhatsApp sending) → messaging sprint.
- Cloudflare account and Worker deployment → before staging goes live (ADR-0016).
- Production egress must allow `api.pwnedpasswords.com` (the breached-password check fails open otherwise).

## Risks

- Authentication is held to OWASP ASVS level 3. Every endpoint gets abuse tests (rate limits, enumeration, replay).
- Scope across API, web and mobile is large. If time runs short, passkeys stay at groundwork level and the mobile screens ship sign-in and two-step first.
