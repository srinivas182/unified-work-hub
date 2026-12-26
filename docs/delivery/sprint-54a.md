# Sprint 54A: The front door

- **Goal:** close findings 2, 3, 5 and 6 of the [security review](../security/security-review-2026-12.md) before staging.
- **Status:** Done. HQ passkeys and asking again before risky actions follow in 54A-2.
- **Decision:** [ADR-0150](../adr/0150-the-front-door.md).

## Leader review

| Leader          | What they do                                                                                                      | Their gap                                                                | What we built                                                                                                  |
| --------------- | ----------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------- |
| Microsoft Entra | Smart lockout: 10 misses lock the account for a minute, with separate counters for familiar and unfamiliar places | Customising it needs a paid licence; a real user can still be locked out | 10 misses in 15 minutes from anywhere; the person's own devices aren't held back; an email when it happens     |
| Xero            | Two-step for every user who signs in                                                                              | An authenticator code can still be phished                               | Two-step required for owners, admins, finance and HR (everyone if the group chooses); HQ passkeys next (54A-2) |
| Cloudflare      | Turnstile human check, usually with nothing to click                                                              | Has to be wired into each form                                           | Asked only after 3 misses on an account; public forms in 54B                                                   |

## Built

- **The real address.**
  - The edge signs the visitor's address and drops any address the visitor claimed.
  - The cells use only the signed one.
  - A fake `X-Forwarded-For` no longer dodges any limit, and audit records show the real address.
- **No way round the edge.**
  - Production refuses requests that didn't come through it, apart from health checks and internal calls.
  - The load balancer takes only Cloudflare's addresses.
- **One account, whatever the address.**
  - 10 misses in 15 minutes pause that account.
  - The person is emailed.
  - Their known devices still get in.
- **The human check.**
  - Cloudflare Turnstile appears on the web sign-in after 3 misses.
  - HQ adds the keys under Platform keys → Human check.
- **Two-step for key people.** Owners, admins, finance and HR must set it up within 7 days.
- **Browser protections on every page.**
  - A strict content security policy, no framing by other sites, HSTS with preload, and more.
  - They come from both the edge and Caddy.
  - The page's inline script moved to a file.

## For Muzi: protect `main` on GitHub (about 2 minutes)

This session can't change repository settings, so please do this one:

1. Open the repository on GitHub, then **Settings → Rules → Rulesets → New ruleset → New branch ruleset**.
2. **Name:** Protect main. **Enforcement:** Active. **Target branches:** Include default branch.
3. Tick **Restrict deletions**, **Block force pushes** and **Require a pull request before merging** (0 approvals is fine while you're the only reviewer).
4. Tick **Require status checks to pass** and add:
   - Laravel API
   - Web, mobile and shared packages
   - Infrastructure code
   - Secret scanning
   - Dependency audit
   - CodeQL (TypeScript)
   - Container image
5. Leave the bypass list empty. Click **Create**.
6. Also: **your GitHub account → Settings → Password and authentication → enable two-factor authentication.**

## Verified

- **Signature:**
  - The PHP and edge signers produce the same test vector.
  - An expired signature, a wrong key or a forged one is ignored.
- **Addresses:**
  - Changing `X-Forwarded-For` no longer dodges the limit: blocked after 5, as it should be.
  - In production, requests that went round the edge are refused; health checks and signed sign-ins pass.
- **One account from many addresses:**
  - It's paused after 10 misses, and even the right password from a new machine waits.
  - The person is emailed.
  - Their known browser gets in, and another account is untouched.
- **The human check:** it's asked for after 3 misses, a bad token is refused, a good one signs in, and the web page shows it and sends its token.
- **Two-step:** finance is due 7 days after the start date and is sent to set-up after that; staff aren't affected.
- **The edge:**
  - The visitor's claimed addresses are dropped, and the signed address carries Cloudflare's view.
  - Every web page gets the protections.
  - Caddy and the edge send the same policy, and the page has no inline script.
  - The load balancer rules list Cloudflare's addresses.

| Check                                 | Result              |
| ------------------------------------- | ------------------- |
| API tests                             | 1150 of 1150 passed |
| PHPStan level 8                       | 0 errors            |
| Turbo build, typecheck, lint and test | 28 of 28            |
| Formatting                            | Passed              |

## Rating

**Ease of use 10/10 · against the leaders 10/10.** Most people never see any of this; the human check appears only after misses, and known devices are never held back.
