# Sprint 20D: Signing in and access

- **Goal:** Signing in takes one tap, and admins see exactly what each person can do.
- **Status:** Done.
- **Done when:** People sign in with Google, Microsoft or a passkey (two-step rules still apply); roles are chosen per area and shown as pictures; an admin can see the app as a person or a role; the company switcher shows logos and recent companies.

Decisions: [ADR-0039](../adr/0039-social-sign-in-passkeys-and-view-as.md). Competitor review: [sprint-20d](competitor-reviews/sprint-20d-access.md). Scorecard: [ux-scorecard.md](ux-scorecard.md). Previews: [previews/sprint-20d](previews/sprint-20d/).

## Sub-sprints

| #     | Subject                        | Delivered                                                                                                                                                                                                                  |
| ----- | ------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 20D.1 | Google, Microsoft and passkeys | "Continue with Google/Microsoft" and "Sign in with a passkey" on the sign-in page; connect accounts and add or remove passkeys under Security; Google and Microsoft on the phone, back into the app. Behind feature flags. |
| 20D.2 | Roles you can see              | Roles as cards with one square per area; each area set with one tap (no access, can see, full access) and switches under "Details"; comparison grouped by area with ticks.                                                 |
| 20D.3 | See the app as someone else    | "See as" on People and "Try it" on Roles: the menu, pages and buttons follow that person or role, with a banner; changes are off; audited.                                                                                 |
| 20D.4 | Company switcher               | The menu header opens a list with logos and colours, recent companies first, search when there are many, arrow keys, and a note when a company opens its own address.                                                      |

## Verified

- **API:** 413 tests. New ones:
  - Passkeys run the real WebAuthn checks with a pretend device: add, list, sign in without a code, refuse an unsigned answer, use each ticket once, stay tied to one address, and only the owner can remove one.
  - Google and Microsoft: strict matching, nothing revealed, two-step still asked, a wrong audience or nonce refused, state used once, never finishing in another workspace, and the phone code swap.
  - "See as": admins only, audited, and no reach into another workspace.
- **Web:** 87 tests, including the sign-in buttons, the no-match message, the code swap, changes blocked while seeing as someone, area choices on roles, "Try it" and the new switcher.
- **Phone:** 39 tests, including Google sign-in in the browser and back.

## Personal data (POPIA)

- For Google and Microsoft accounts we keep only the provider's account id and the email it reported.
- For passkeys we keep only the public key and a counter. The private key never leaves the device.
- Nothing new goes to AI providers.
- "See as" shows permissions, not anyone's data, and is audited.

## Waiting for secrets

Google and Microsoft sign-in work in tests and are switched off by default. For staging they need the existing Google and Microsoft app secrets plus one more redirect address registered with both: `https://app.<domain>/api/v1/auth/social/relay`.
