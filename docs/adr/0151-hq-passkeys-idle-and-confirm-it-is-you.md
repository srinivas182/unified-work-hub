# ADR-0151: HQ passkeys, idle sign-out and "confirm it's you"

- **Status:** Accepted
- **Date:** 2026-12-27
- **Sprint:** 54A-2
- **Source:** finding 5 of the [security review](../security/security-review-2026-12.md); follows [ADR-0150](0150-the-front-door.md).

## Context

ADR-0150 made two-step sign-in compulsory for the people who hold the keys. Three gaps were left:

- **HQ staff only had authenticator codes.** A fake HQ sign-in page can relay a password and a six-digit code to us in real time. HQ can see every customer, so it's the most valuable account to phish.
- **An HQ session lasted as long as the browser stayed open.** A laptop left unlocked in a coffee shop is an open door to every customer.
- **A stolen session was as good as a fresh sign-in.** Someone who steals a session cookie (infostealer malware), a phone's access token, or just sits at an unlocked laptop could change where salaries are paid, make themselves an admin, create an API key or export everything.

## Decision

1. **HQ passkeys.**
   - HQ staff can add passkeys (WebAuthn) under **My sign-in**, after typing their HQ password.
   - A passkey is tied to the real HQ address (`hq.<platform domain>`), and the device must check it's the person (user verification). A lookalike site's origin fails the check, so there's nothing to phish.
   - Signing in with one counts as two-step on its own. Staff who haven't set up an authenticator, and disabled staff, can't use one.
   - Kept in a new `hq_passkeys` table (platform data on the control plane, no tenant); public keys only.
   - The ceremonies live in a small shared helper (`App\Support\Security\WebAuthn`) so HQ doesn't reach into the Identity module.
2. **HQ signs out after 30 minutes without activity** (`UWH_HQ_IDLE_MINUTES`).
   - The server checks the time since the last request on every HQ call and ends the session with `hq-idle` when it's too long.
   - The browser counts clicks and keys too: it warns at 28 minutes ("Still there?"), quietly tells the server someone is reading, and signs out at 30. The sign-in page says why.
3. **"Confirm it's you" before risky actions.**
   - Route middleware `recent-auth` (and `RecentAuth::require()` where only some changes are risky) answers `403 confirm-it-is-you` unless this session or phone token confirmed in the last 10 minutes.
   - The person confirms with their password, an authenticator or recovery code, or their passkey (`POST /me/confirm`). Five wrong tries in 15 minutes are blocked, and every attempt is audited.
   - The confirmation belongs to one browser session (kept in the session) or one phone token (kept in the cache under a hash of the token). Confirming on one device doesn't open another, and signing out ends it.
   - Requests made with a developer API key get `needs-a-person`: these actions always need a person.
   - The web app's API client catches the answer, shows the **Confirm it's you** dialog, and sends the request again once. Cancelling leaves the change unsaved.
   - Covered now:
     - **Money:** where an employee is paid (a new account number, or a different bank, branch or account type), finalising a pay run, a supplier's new bank details and confirming them, connecting a bank feed, the subscription's payment method and cancelling it.
     - **Access:** changing someone's role or removing them, creating, changing or deleting roles, the group's security rules and single sign-on, developer keys, webhooks and webhook secrets.
     - **Data:** exporting your data, asking for it to be deleted, and approving someone else's request.

## Alternatives considered

- **GitHub's two-hour window.** Longer windows are friendlier, but most of our risky actions move money. Ten minutes covers a sitting of changes; a payroll officer confirms once per pay run.
- **Ask on every risky request.** Safest, but people would confirm without reading. A short window per device keeps the prompt meaningful.
- **Device-bound sessions (DBSC).** Google is rolling these out in Chrome, and they would make stolen cookies useless. We'll adopt them when browser support is broad; "confirm it's you" protects the most damaging actions until then.
- **Second-person approval for bank changes.** Stronger still against an insider, and planned for payroll in 54C. Suppliers already need someone else to phone and confirm.

## Consequences

- One extra step a few times a month for owners, admins, finance and HR. Everyone else never sees it.
- The test suite turns the check off by default (`UWH_RECENT_AUTH=false`, `UWH_HQ_IDLE_MINUTES=525600`). Its own tests turn it back on.
- The phone app doesn't do any of these actions today; the confirm endpoint already works with phone tokens for when it does.
