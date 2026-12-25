# ADR-0132: Rewards v2 (badges, thanks by name) and the security bug bounty

- **Status:** Accepted
- **Date:** 2026-12-26
- **Sprint:** 46B
- **Builds on:**
  - ADR-0033 (ideas and issues, sent to HQ without names);
  - ADR-0080 (rewards ledger);
  - ADR-0085 (security compromises);
  - ADR-0131 (partner programme).

## Context

Sprint 46's done-when ends with "contributors see their rewards". Rewards v1 gave money off for accepted ideas and confirmed bugs, but people couldn't see what they had given and earned in one place, and What's new never said who asked for a change.

We also had no public way for security researchers to report problems, and no `security.txt`. Leaders run bounties through HackerOne or Bugcrowd, and the same feedback tools that notify voters don't credit them by name.

## Decision

1. **Contributions are worked out, not stored.** `GET /feedback/mine` returns:
   - what you shared, how many were taken on and shipped;
   - the rewards you earned;
   - seven badges computed from your own items (first step, idea maker, shipped it, bug finder, bug hunter at 5, crowd favourite at 10 votes, top contributor at 10).

   Badges can't drift from the items, and there's no new table to keep in step. Only your own items count, under the normal tenant scope and RLS.

2. **Thanks by name is opt-in, per item.**
   - The submit form has "Thank me by name in What's new when it ships", off by default.
   - When ticked, the cell stores `credit_name` as "first name at workspace name" and sends it with the item to HQ.
   - Nothing else changes: HQ still sees no person's name or email unless they chose this (ADR-0033).
3. **What's new thanks the people behind it.**
   - In HQ, a What's new note can pick the shipped ideas and issues it covers (`feedback_ids`).
   - HQ stores the sorted, unique credits of those items as `thanks`, and sends them to every cell with the note.
   - Workspaces show "Thanks to … for asking." under the note.
4. **The bug bounty lives on the control plane.**
   - Public `POST /api/v1/security/reports` (limited to 5 an hour per address, plus a hidden field that bots fill in) and `GET /api/v1/security/thanks`, reached through `app.<platform domain>`; the edge sends `/api/v1/security/*` to the control plane.
   - Each report gets a reference (`SEC-7K2Q9`) and an acknowledgement email.
   - HQ triages in **Security reports**, which needs a new `security.manage` ability (admins and owners only, since these are unfixed findings).
   - Statuses: new, checking, confirmed, not a problem, already reported, fixed. Confirming needs a severity.
   - Rewards by severity: low R1,000, medium R5,000, high R15,000, critical R40,000. Staff can change the amount. Every status change emails the researcher; changes are in the HQ audit log.
   - The public hall of thanks lists fixed reports whose reporters agreed, by name and month only: never the finding or the email.
5. **`security.txt` comes from the edge**, on every address, per RFC 9116. It points at the security page and its Expires date is always about six months ahead, so it never goes stale.

## Consequences

- Contributors see their rewards (the Sprint 46 done-when) without extra data to maintain.
- Naming is a choice made at the moment of sharing, which fits POPIA's purpose and minimum rules.
- We take on the cost of a public intake form. Rate limits, the hidden field and the 30-character minimum keep the noise down; HQ triage is the control.
- Paying rewards is recorded (paid or not), not automated. Paystack payouts are planned with partner payouts.
