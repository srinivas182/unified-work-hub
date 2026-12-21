# Sprint 3: Identity and sign-in

- **Weeks:** 5–6
- **Goal:** Let people create accounts and sign in securely.
- **Status:** In progress.
- **Done when:** A new group signs up, invites a colleague, and both sign in with two-step security.

## Decisions (approved 2026-12-21)

| Decision | Record |
|---|---|
| Sign-in accounts live in each cell; the control plane only keeps hashed identifiers for "find my workspace" | [ADR-0013](../adr/0013-identity-per-cell.md) |
| Web stays signed in with secure cookies; mobile uses 15-minute tokens with rotating refresh tokens | [ADR-0014](../adr/0014-web-cookie-sessions-mobile-tokens.md) |
| Control plane is a module in `apps/api`, deployed separately (`UWH_ROLE`) | [ADR-0015](../adr/0015-control-plane-in-same-codebase.md) |
| Cloudflare for SaaS at the edge; cells trust only a signed tenant header | [ADR-0016](../adr/0016-edge-cloudflare-for-saas.md) |
| Tenant context in session-level database settings (amends ADR-0004) | [ADR-0017](../adr/0017-tenant-context-session-settings.md) |

## Deliverables

| Deliverable | Status |
|---|---|
| Sign-up creates the person, their group, first company and web address (`{slug}.<platform domain>`) | Planned |
| Sign-in, sign-out, password reset, email verification; breached-password check; rate limits; new-device email | Planned |
| Two-step sign-in (authenticator app + recovery codes); group setting to require it | Planned |
| Passkey groundwork behind the `passkeys` feature flag | Planned |
| Invite by email, or by cell number with a one-tap WhatsApp share link | Planned |
| "Your devices": list and sign out sessions and phones | Planned |
| Control plane: cells, customer directory, web addresses, workspace finder | Planned |
| Edge: Cloudflare Worker that maps web addresses to cells and signs the tenant header; cells verify it | Planned |
| Web and mobile screens: sign-up, sign-in, two-step, reset, accept invite | Planned |
| Competitor review: onboarding and first-day setup (carried from Sprint 2) | Planned |

## Design

### Modules

| Module | Role | Owns |
|---|---|---|
| `Organisation` | cell | groups, companies, web addresses (`domains`) — minimal; branding is Sprint 4 |
| `Identity` | cell | users, memberships, invitations, two-step secrets, recovery codes, known devices, refresh tokens, sign-in handoffs |
| `ControlPlane` | control-plane | cells, directory groups, directory hosts, workspace finder entries |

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

## Risks

- Authentication is held to OWASP ASVS level 3. Every endpoint gets abuse tests (rate limits, enumeration, replay).
- Scope across API, web and mobile is large. If time runs short, passkeys stay at groundwork level and the mobile screens ship sign-in and two-step first.
