# ADR-0039: Sign in with Google, Microsoft or a passkey; see the app as someone else

- **Status:** Accepted
- **Date:** 2026-12-22
- **Sprint:** 20D
- **Related:** ADR-0014 (sessions and tokens), ADR-0018 (company addresses), ADR-0020 (permissions)

## Context

Sign-in was email or cell number, a password and a two-step code. The leaders all offer "Sign in with Google/Microsoft", and passkeys are becoming normal. Admins also had no way to check what a role or a person can do, other than reading a list of permissions.

## Decision

1. **Google and Microsoft through OpenID Connect**, using the same apps as the inbox and calendar. Both send the browser to one fixed address on the shared app host (`/api/v1/auth/social/relay`), which only bounces it to the workspace that started (like the inbox, Sprint 8). The workspace checks a single-use state it issued, the nonce, the audience and the expiry of the ID token. The token comes straight from the provider's token endpoint over TLS, so no separate signature check is needed (OpenID Connect Core 3.1.3.7).
2. **Matching is strict.**
   - A Microsoft account is matched only by the tenant and object id that a signed-in person connected under Security, never by email (organisations can set unverified addresses).
   - A Google account may match by email the first time, if Google says it is verified and the address here is confirmed. It is then connected for next time.
   - Membership of the workspace is checked every time.
   - Failures never say whether an account exists.
3. **The usual next step still applies.** Google or Microsoft hands off with the existing single-use handoff code, so two-step sign-in and "set it up by" rules run exactly as after a password. On the phone, the browser returns to the app (`unifiedworkhub://sign-in?code=…`), which swaps the code for tokens.
4. **Passkeys are finished** on the groundwork from Sprint 3 (web-auth/webauthn-lib).
   - Each passkey belongs to the web address it was made on.
   - Adding one needs the person's password.
   - The device must check it's the person (user verification), so signing in with a passkey counts as two-step sign-in.
   - Sign-in uses discoverable credentials with a single-use ticket. Counters and backup flags are checked by the library.
5. **Both stay behind feature flags** (`social-sign-in`, `passkeys`), switched on per customer from the HQ console.
6. **See the app as someone else.** People who manage roles can see the menus, pages and buttons that a person (`GET /people/{id}/view-as`) or a role ("Try it" on Roles) gets.
   - It does not sign in as them. Lists still show what the admin can see, and every change is blocked in the web app while it is on.
   - Each person viewed is recorded in the audit log.
7. **Permissions are chosen per area** (no access / can see / full access), with each permission as a switch under "Details", and each role shown as a card with one coloured square per area.

## Consequences

- One more redirect address to register with Google and Microsoft (`UWH_SIGN_IN_OAUTH_REDIRECT`), added to the staging secrets list.
- `social_accounts` (new) and `passkeys` are person-owned tables, like passwords, not tenant-owned. Isolation comes from the membership check on every sign-in and from passkeys being tied to one web address.
- Real "sign in as" (impersonation) is not offered. It would need consent and a time limit, and would make audit trails harder to read. Revisit only if support asks for it.
- Official Google and Microsoft button artwork is added at launch under their branding rules. Until then the buttons use a plain letter mark.
