# Sprint 4: Groups, companies and branding

- **Weeks:** 7–8
- **Goal:** Model groups and companies with their own identity.
- **Status:** Engineering complete, awaiting review.
- **Done when:** Gatsheni, Ekasi and Julocode each have their own branded sign-in page and web address.

Decisions: [ADR-0018](../adr/0018-company-addresses-branding-and-custom-domains.md) (approved 2026-12-21). Competitor review: [sprint-04-branding](competitor-reviews/sprint-04-branding.md).

## Sub-sprints

| #   | Subject                      | Delivered                                                                                                                                                                                                                      |
| --- | ---------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| 4.1 | Group and companies          | Rename the group; add, rename and archive companies (never the last one); each new company gets `{slug}.<platform domain>` straight away; directory kept in sync                                                               |
| 4.2 | Branding                     | Logo upload (PNG/JPEG/WebP, decoded and re-encoded as PNG ≤ 512 px, metadata removed, content-hash names on a public disk); brand colour with live preview and readability check; wording overrides from a fixed list of terms |
| 4.3 | Web addresses and HTTPS      | Add your own domain → control plane creates a Cloudflare custom hostname → DNS records shown → "check again" → active domains route and become the company's main address; pending domains never route                         |
| 4.4 | Branded sign-in and switcher | Public `GET /workspace` returns the address's company branding; branded sign-in on web and mobile; switcher opens another company's address already signed in (handoff carries "two-step passed"), or switches in place        |
| 4.5 | Apps and verification        | Branding applied across web and mobile; Companies and Company pages on web; tests, docs, review                                                                                                                                |

## Who can do what (until Sprint 5)

Group owners and admins manage the group and all companies. Company admins manage their own company's branding and addresses. Staff can see their companies only. These rules are Laravel gates defined by Identity; Organisation only asks (`Abilities::MANAGE_GROUP`, `Abilities::MANAGE_COMPANY`).

## Verified

- **API:** 157 tests (PostgreSQL, `uwh_app`), PHPStan level 8, Pint. New tests cover:
  - companies, branding validation and markup stripping, and access by role;
  - logos: all three formats re-encoded and resized, hidden trailing bytes dropped, SVG/fake/GIF refused, replace and remove;
  - custom domains: records shown, no routing until active, our own and taken addresses refused, service outage message, removal;
  - the Cloudflare client and active-only-when-certificate-active, hosting-cell checks, no domain theft between workspaces;
  - switching: handoff without a second two-step prompt, prompt still required for other handoffs, in place on mobile, invisible companies refused;
  - **cross-tenant tests** for companies, branding, logos, domains and switching.
- **Web:** 16 tests. **Mobile:** 14 tests. Type checks, lint and formatting are clean.

## Database changes (expand-only)

- `companies`: `brand_color`, `logo_path`, `wording` (jsonb), `archived_at`.
- `domains`: `status`, `provider_id`, `dns_records`, `failure_reason`, `last_checked_at`.
- `sign_in_handoffs`: `two_factor_passed`.
- Control plane: `cp_custom_hostnames`.

## Carried forward

- Branded emails → Sprint 8; group view across companies → Sprint 12; favicon/app icon and personal preferences → Sprint 17 (from the competitor review).
- Production brand-asset storage needs the S3 driver package (`league/flysystem-aws-s3-v3`) and a public CDN prefix → Sprint 6, with the first live cell.
- Cloudflare zone ID and API token (as secrets) → when the account details are shared.
