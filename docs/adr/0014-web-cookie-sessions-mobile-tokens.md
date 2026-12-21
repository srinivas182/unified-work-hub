# ADR-0014: Secure cookies for web, short-lived tokens for mobile

- **Status:** Accepted
- **Accepted:** 2026-12-21 by product owner
- **Date:** 2026-12-21
- **Deciders:** Product owner, CTO/architect

## Context

The web app and the mobile app call the same API (ADR-0003). Browser storage is reachable by any script on the page, so a single cross-site scripting bug could steal a token kept there. Mobile apps have no cookie jar to share with a browser, but they do have hardware-backed secure storage.

## Decision

- **Web:** Laravel Sanctum's single-page-app mode. The session lives in an HttpOnly, Secure, SameSite=Lax cookie, encrypted, stored in Valkey. State-changing requests need the CSRF token (`XSRF-TOKEN` cookie sent back as a header). The web app is served from the same web address as the API (`https://<company address>/` with the API at `/api/v1`), so cookies stay first-party, including on custom domains.
- **Mobile:** Sanctum personal access tokens. An access token lasts 15 minutes and is renewed with a refresh token that lasts 30 days, is used only once (rotated on every renewal), and is kept in the device's secure storage (Keychain / Keystore via `expo-secure-store`). Reusing an old refresh token revokes the whole chain.
- Every session and token is listed under "Your devices", where the person can sign out any of them. Sessions are renewed on sign-in and after two-step verification (no session fixation).

## Alternatives considered

- **Bearer tokens for web too.** Simpler, but tokens in browser storage can be stolen by any injected script. Rejected.
- **Long-lived mobile tokens.** A stolen phone backup would give lasting access. Rejected.

## Consequences

- The web app's development server proxies `/api` so cookies stay first-party locally (already set up in Sprint 2).
- The API keeps two authentication guards, both covered by tests.
