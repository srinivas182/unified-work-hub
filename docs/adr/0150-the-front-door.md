# ADR-0150: The front door

- **Status:** Accepted
- **Date:** 2026-12-26
- **Sprint:** 54A
- **Source:** findings 2, 3, 5 and 6 of the [security review](../security/security-review-2026-12.md).

## Context

Before deployment, the security review found four gaps at the front door:

- **Addresses could be faked.** The API trusted `X-Forwarded-For` from anyone (`trustProxies(at: '*')`), so a fake address dodged every per-address limit. This was proven: 8 wrong passwords in a row with changing fake addresses, and no block.
- **One account could be guessed at from many machines.** The limit counted an account per address, so a botnet wasn't capped.
- **Two-step was optional for the people who hold the keys:** owners, admins, finance and HR.
- **The web app's pages carried no browser protections**, so a fake site could frame the sign-in page.

## Decision

1. **The visitor's address comes signed from the edge.**
   - The edge worker reads Cloudflare's view of the caller (`CF-Connecting-IP`). It signs it as `X-UWH-Client`: `v1.<payload>.<HMAC-SHA-256 of "c1.<payload>">`, valid for 60 seconds, with the existing `UWH_EDGE_KEY`.
   - The worker drops `X-Forwarded-For`, `X-Real-IP`, `True-Client-IP`, `Forwarded` and `X-Client-IP` from what the visitor sent.
   - Laravel checks the signature first (`EdgeClientAddress`, prepended to every request) and uses that address. Every other address header is removed.
   - Proxies are still trusted for host, scheme, port and prefix, but no longer for the address.
   - The PHP and TypeScript signers share a test vector.
2. **Nothing goes round the edge.**
   - In production (`UWH_EDGE_REQUIRE_CLIENT`), a request without a valid signed address is refused with `edge-required`. Internal calls (signed separately) and health checks are let through.
   - The cell's load balancer accepts only Cloudflare's published addresses (`do-loadbalancer-allow-rules`).
3. **One account, whatever the address.**
   - Ten wrong passwords in 15 minutes pause sign-in for that account. The limits per account-and-address (5 a minute) and per address (30) stay.
   - The person is emailed when it happens.
   - A device the person signed in on before isn't held back, so attackers can't lock real people out.
   - The answer is the same whether or not the account exists.
4. **Cloudflare Turnstile, the human check.**
   - After 3 misses on an account, the web sign-in asks for it. Most people see nothing to click.
   - HQ sets the keys under Platform keys → Human check. Without keys nothing is asked, and the limits still hold.
   - If Cloudflare can't be reached, sign-in is let through and the miss is logged.
   - The phone app relies on the limits.
5. **Two-step for the people who hold the keys.**
   - This covers group owners, group admins, group finance, company owners, company admins, finance and HR.
   - They must set up two-step within 7 days, counted from 27 December 2026 or from when they joined, whichever is later. This applies whatever the group chose.
   - The group's own rule still applies to everyone else.
6. **Browser protections on every page.**
   - The edge adds them to every web page, and the cell's Caddy adds the same (a test keeps the two identical):
     - CSP: scripts only from us and Turnstile, `object-src 'none'`, `frame-ancestors 'none'`;
     - HSTS with preload;
     - `X-Frame-Options: DENY`;
     - `nosniff`;
     - `Referrer-Policy`;
     - `Permissions-Policy`;
     - `Cross-Origin-Opener-Policy`.
   - The page's one inline script moved to `/boot.js`, so the policy allows no inline scripts.

## Consequences

- **Deploy order:** the edge worker first, then the cells and the control plane. The control plane needs `UWH_EDGE_KEY` (see `docs/operations/production.md`).
- **Audit and alert addresses are now the real ones.**
- **GitHub protection (finding 1)** can't be set from here. Muzi turns it on in the repository settings, as the sprint report shows.
- **Moved to 54A-2:** passkeys and a shorter idle time for HQ staff, and asking for the password again before risky actions.
