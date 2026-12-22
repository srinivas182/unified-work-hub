# Competitor review: groups, companies and branding

**Sprint:** 4 **Reviewer:** CTO/architect (Claude) **Date:** 2026-12-22
**Focus:** one sub-sprint per subject (see `sprint-04.md`). Based on vendors' help pages and community forums; not hands-on trials.

## 4.1 Several companies in one account, and switching between them

|                           | What they do                                                                                                                                                                                                                                                                                           | Gap we can close                                                                                     |
| ------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------- |
| **Odoo**                  | Several companies in one database; a company selector in the top bar, where people can activate one or several companies at once. There's no built-in way to stop a user selecting several companies (third-party apps add it). Turning on multi-company moves a Standard customer to the Custom plan. | Restricting who sees which company is built in (memberships plus row-level security), on every plan. |
| **Zoho One**              | One organisation; separate apps share a directory.                                                                                                                                                                                                                                                     | No per-company identity inside one organisation.                                                     |
| **monday.com / Bitrix24** | One account = one brand. Groups of companies usually run separate accounts.                                                                                                                                                                                                                            | One login across a group's companies, each with its own identity.                                    |

**What we did:** companies are added in one step, each with its own address. People only see their companies. The switcher moves to a company's own address already signed in, or switches in place.

## 4.2 Logo, colours and wording

|                | What they do                                                                                                                                                                                           | Gap we can close                                                           |
| -------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------- |
| **monday.com** | Admins change the account logo shown top-left (a 40 × 40 PNG is recommended). Community requests ask for more branding across the interface and room for long logos. Form branding needs the Pro plan. | Wide logos (up to 512 px), brand colour across the whole app, per company. |
| **Bitrix24**   | Company name or logo replaces "Bitrix24" (PNG with a transparent background, at most 444 × 110 px). Some options depend on the plan.                                                                   | Per-company branding inside one account; automatic readable text colour.   |
| **Zoho One**   | Logo and favicon customisation for portals. The community asks for organisation-wide rebranding (logo, colours, custom domain) in the admin panel.                                                     | Branding is one screen per company, applied everywhere.                    |
| **Odoo**       | Company details and document layouts per company.                                                                                                                                                      | Wording overrides per company ("ticket" instead of "job") as data.         |

**What we did:** logo upload (cleaned and resized automatically), colour picker with a live preview and a readability check, and wording overrides from a fixed list of terms. Applied on the sign-in page, in the web app and in the mobile app.

## 4.3 Own web address and HTTPS

|                | What they do                                                                                                                                                                                                             | Gap we can close                                                                                            |
| -------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------- |
| **Bitrix24**   | Company subdomain on `bitrix24.com`. Your own domain needs a Professional plan or higher, means **handing over the domain's name servers** to Bitrix24, and sending proof to support. Free SSL is renewed automatically. | One CNAME record at your current DNS provider. No name-server transfer, no support ticket, HTTPS automatic. |
| **Zoho One**   | Custom domain mapping for portals, with verification. Mapping the Zoho One home itself to your own domain is a community request.                                                                                        | The whole workspace runs on the company's domain.                                                           |
| **monday.com** | A `*.monday.com` subdomain. Your own domain is a community request.                                                                                                                                                      | Same as above.                                                                                              |

**What we did:** every company gets a free address, and can add its own domain with step-by-step DNS records, a "check again" button and automatic HTTPS (Cloudflare for SaaS, ADR-0018).

## 4.4 Branded sign-in page

None of the four shows a different brand per company of the same customer on its sign-in page. Bitrix24 and monday.com show one account brand; Zoho shows Zoho. **What we did:** each company's address shows its own logo, colour and name before sign-in, so clients see the company, not us.

## Recommendations carried forward

1. **Branded emails:** invitations, password resets and notifications should carry the company's name and logo, sent as "Ekasi iT Solutions via Unified Work Hub". → Sprint 8 (messaging), with per-company sending domains later.
2. **Favicon and app icon per company** (browser tab, home-screen icon). → Sprint 17 (set-up from a description).
3. **Group view across companies** (Odoo lets you activate several companies at once): group-level people should see everything together, with a company filter. → Sprint 12 (dashboards).
4. **Personal preferences** (light/dark, density, language) per person, separate from company branding. → Sprint 17.
5. **Don't copy:** plan-gated branding basics (monday.com, Bitrix24), name-server transfers (Bitrix24), and per-app branding settings (Zoho).

## Sources

- Odoo: [Multi-company docs](https://www.odoo.com/documentation/17.0/applications/general/companies/multi_company.html), [Companies (plan notes)](https://www.odoo.com/documentation/saas-17.4/applications/general/companies.html), [Switch company access app](https://apps.odoo.com/apps/modules/19.0/switch_company_access_dh)
- Zoho One: [Customize portal](https://help.zoho.com/portal/en/kb/one/admin-guide/portals/customization/articles/customize-portal), [Rebranding options request](https://help.zoho.com/portal/en/community/topic/rebranding-options-for-zoho-one), [Custom URL question](https://help.zoho.com/portal/ar/community/topic/customize-zoho-one-dashboard-and-url)
- monday.com: [Account customization](https://support.monday.com/hc/en-us/articles/115005321529-Account-customization-settings), [Custom domain question](https://community.monday.com/t/can-we-have-a-custom-domain-name/13306), [More branding request](https://community.monday.com/t/allow-more-business-branding-across-the-interface/91622)
- Bitrix24: [Name and logo](https://helpdesk.bitrix24.com/open/14917000/), [Connect your own domain](https://helpdesk.bitrix24.com/open/14917184/)
