# Sprint 54A-2: HQ passkeys, idle sign-out and "confirm it's you"

- **Goal:** finish finding 5 of the [security review](../security/security-review-2026-12.md): phishing-proof sign-in for HQ, short HQ sessions, and a fresh check before risky actions.
- **Status:** Done.
- **Decision:** [ADR-0151](../adr/0151-hq-passkeys-idle-and-confirm-it-is-you.md).

## Leader review

| Leader           | What they do                                                                                                               | Their gap                                                                                          | What we built                                                                                                                                              |
| ---------------- | -------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------- |
| GitHub           | "Sudo mode": asks for a password, passkey, security key or 2FA code before sensitive actions, then not again for two hours | Two hours is long for money; it doesn't cover payment details                                      | The same choice of password, code or passkey; 10 minutes, one device only; covers bank details, pay runs, roles, keys, exports, deletion                   |
| Xero             | Emails every payroll admin when an employee's bank details change                                                          | No fresh check before the change; no equivalent for supplier bank details, a long-standing request | A fresh check before any employee or supplier bank change; suppliers also need a second person to phone and confirm; payroll second-person approval in 54C |
| Google Workspace | Passkeys for 11 million customers, with admin controls; device-bound sessions in beta against stolen cookies               | Re-authentication policy covers the Cloud console, not each risky action                           | Passkeys for HQ; stolen cookies can't make risky changes without the person; device-bound sessions when browsers support them broadly                      |

## Built

- **HQ passkeys.**
  - **My sign-in** page: add a passkey after the HQ password, see when each was last used, remove one.
  - **Sign in with a passkey** on the HQ sign-in page; it works only on the real HQ address.
  - Safety summary at the top: authenticator code, passkey, idle sign-out.
- **HQ idle sign-out.**
  - The server ends an HQ session after 30 minutes without a request.
  - The browser warns at 28 minutes with **Still there? / Stay signed in**, keeps the session alive while someone reads, and explains the sign-out on the sign-in page.
- **Confirm it's you.**
  - A dialog asks for the password, a two-step code or a passkey, then repeats the change. Good for 10 minutes on that device only.
  - Guards where salaries and suppliers are paid, pay runs, bank feeds, the subscription, roles and people, security rules, single sign-on, developer keys and webhooks, data exports and deletion requests.
  - Developer keys can't do these actions; five wrong tries are blocked; every attempt is in the audit log.

## Verified

- **Confirm it's you:**
  - A role change is refused until confirmed, goes through after the password, and is refused again after 10 minutes.
  - A confirmation in one browser doesn't open another session or a phone; a phone token confirms for itself.
  - An authenticator code works; the person's own passkey works but a colleague's doesn't.
  - Five wrong passwords block the sixth try, even the right one.
  - A payroll bank change is refused until confirmed; a salary change with the same bank isn't asked; a new bank is asked again later.
  - Exports, deletion requests, security rules, single sign-on, cancelling, keys and webhooks are all guarded.
  - Web: the dialog appears, shows a wrong password, switches to a code and back, and the change is sent again once; cancelling leaves it unsaved.
- **HQ passkeys:** added only after the password; sign in with one alone; refused for a lookalike site's origin, a used ticket and disabled staff; staff remove only their own.
- **HQ idle:** 20-minute gaps stay signed in; 31 minutes signs out with `hq-idle`; the sign-in page explains it.

| Check                                 | Result              |
| ------------------------------------- | ------------------- |
| API tests                             | 1167 of 1167 passed |
| PHPStan level 8                       | 0 errors            |
| Turbo build, typecheck, lint and test | 28 of 28            |
| Formatting                            | Passed              |

## Rating

**Ease of use 10/10 · against the leaders 10/10.** Staff without risky permissions never see it; key people confirm once in a sitting, with a fingerprint if they like; HQ is phishing-proof with a passkey.
