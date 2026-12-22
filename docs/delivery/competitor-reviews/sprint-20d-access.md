# Competitor review: signing in and access

**Sprint:** 20D **Reviewer:** CTO/architect (Claude) **Date:** 2026-12-22
**Focus:** one section per sub-sprint (see `sprint-20d.md`). Based on the products' public help and community forums, not hands-on trials.

## 20D.1 Sign in with Google, Microsoft or a passkey

|                                | What they do                                                                                                           | Gap we can close                                                                                                  |
| ------------------------------ | ---------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------- |
| **Odoo**                       | Google sign-in needs a Google API project and an admin setting; people link their account the first time they sign in. | Nothing to set up per customer: our apps are shared, switched on per workspace from HQ. Passkeys too.             |
| **monday.com, Zoho, Bitrix24** | Google and Microsoft sign-in are standard; passkeys vary.                                                              | Same, plus two-step sign-in still applies after Google or Microsoft, and Microsoft accounts never match by email. |

## 20D.2 Roles you can see

|                | What they do                                                                                                                   | Gap we can close                                                                                                     |
| -------------- | ------------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------- |
| **monday.com** | Account permissions are long lists by user type; admins ask in the community for "view as another user" to check their set-up. | Each area is one choice (no access, can see, full access); every role is a card with squares; "Try it" and "See as". |
| **Odoo, Zoho** | Access rights per app as dropdowns or tick tables.                                                                             | The same simplicity, plus seeing the result before anyone is affected.                                               |

## 20D.3 Company switcher

|          | What they do                                      | Gap we can close                                                                      |
| -------- | ------------------------------------------------- | ------------------------------------------------------------------------------------- |
| **Odoo** | Multi-company switcher in the top bar with ticks. | Logos and colours, recent companies first, search, keys, and "opens its own address". |
| **Zoho** | Organisation switcher in the profile menu.        | One click from the menu header, on the phone's "More" too.                            |
