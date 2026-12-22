# ADR-0018: Company web addresses, branding and custom domains

- **Status:** Accepted
- **Accepted:** 2026-12-21 by product owner
- **Date:** 2026-12-21
- **Deciders:** Product owner, CTO/architect

## Context

Each company in a group needs its own identity: logo, colours, wording and web address. Its sign-in page should show the company, not Unified Work Hub ([UX principles](../ux/principles.md)). People who work in several companies need to move between them. Some companies want their own domain (for example `work.ekasi.co.za`) with HTTPS that just works.

## Decision

**Web addresses**

- Every company gets a free platform address, `{company}.<platform domain>`. The address created at sign-up stays as the group's own address.
- A company can add its own domain. The cell asks the control plane, which creates a **Cloudflare custom hostname** (ADR-0016) and returns the DNS records to show the customer:
  - a CNAME to `customers.<platform domain>`;
  - Cloudflare's ownership TXT record.
- Cloudflare issues and renews the HTTPS certificate.
- A custom domain routes traffic only once Cloudflare reports it active. Until then the cell ignores it and the edge has no route for it.

**Switching companies**

- Switching to a company that has its own address moves the person there, already signed in, with the single-use, 2-minute handoff code also used after sign-up (ADR-0014).
- Companies without their own address switch in place. Sessions stay bound to one web address.
- Mobile tokens belong to the group, so the mobile app always switches in place.

**Branding**

- Each company has a brand colour (hex) and a logo. Text colour on the brand colour is chosen automatically for WCAG AA contrast.
- **Wording overrides** come from a fixed list of terms (for example _job_, _client_, _approval_), as data per company (ADR-0008).
- **Logos:** PNG, JPEG or WebP, at most 2 MB. They are decoded and re-encoded as PNG on the server (at most 512 px, metadata removed), so nothing but pixels is stored. SVG is not accepted: SVG files can carry scripts.
- **Logos are served publicly and cached.** Brand assets aren't personal or confidential and must load on sign-in pages before anyone signs in. They live under a public storage prefix with content-hash file names (`brand/<group>/<company>/<sha256>.png`). Every other file stays behind signed links.

**Who can change what (until roles arrive in Sprint 5)**

- Group owners and group admins manage the group and all companies.
- Company admins manage their own company's branding and addresses.
- These rules are Laravel gates defined by the Identity module. Other modules ask the gate and never read memberships.

## Alternatives considered

- **One group address for everyone, with switching in place.** Simpler, but a company's own address would be used only for its sign-in page, and branding would get mixed up. Rejected.
- **SVG logos, cleaned on upload.** Sharper logos, but any gap in the cleaner is a stored cross-site-scripting risk. Rejected.
- **Signed links for logos.** Slower sign-in pages, and links that expire inside cached pages. Rejected.
- **Cells calling Cloudflare directly.** That would spread the Cloudflare credentials to every cell. Rejected: the control plane owns edge configuration.

## Consequences

- The control plane needs `CLOUDFLARE_ZONE_ID` and an API token with custom-hostname rights (supplied as secrets).
- Brand assets need a public bucket prefix and CDN in each region. Locally they're served from `storage/app/public/brand`.
- The CI image needs the GD extension for logo processing.
