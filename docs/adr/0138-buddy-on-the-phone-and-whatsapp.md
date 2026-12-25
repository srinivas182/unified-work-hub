# ADR-0138: My Buddy on the phone and WhatsApp, and the acceptance run

- **Status:** Accepted
- **Date:** 2026-12-26
- **Sprint:** 47B-3
- **Builds on:** ADR-0136, ADR-0137; ADR-0023 (WhatsApp in the inbox); ADR-0063 and ADR-0064 (leave on WhatsApp).

## Context

Sprint 47B's assistant must work in the app, on the phone and on WhatsApp, and its done-when is that a staff member, a company admin and a group owner each complete five everyday tasks by talking to it, every change confirmed and audited.

## Decision

1. **Phone:** the Expo app gets a "My Buddy" screen (More → You) using the same API with `channel: phone`; drafts show as "Waiting for your yes" with "Yes, do it" and "Not now".
2. **WhatsApp, off until a company switches it on** (Assistant settings → "Staff can talk to it on the company's WhatsApp number").
   - A queued listener on `MessageReceived` takes WhatsApp messages to the company number from a staff member's own work number (`StaffDirectory::forPhone`). Customers' messages, unknown numbers and the leave module's own words ("leave", "balance") are left as they were.
   - It acts as that person through the normal API: Identity's new `ActingTokens` contract issues a Sanctum token for that person and workspace that lasts at most five minutes; the listener posts to `/buddy/messages` (`channel: whatsapp`), signs the edge tenant header when the cell requires it, then deletes the token. Guards are cleared before and after, so nobody else's sign-in is used or left behind.
   - The reply goes back on WhatsApp. A draft lists its steps and ends "Reply YES to go ahead, or NO."
3. **"Yes" and "no" answer a waiting draft** in any channel (yes, yebo, ja, ok, go ahead; no, cha, nee, cancel). On WhatsApp, messages within an hour continue the same conversation.
4. **Shared schemas in the catalogue are followed** (`$ref`), and a change (PATCH, PUT) sends only what changes: nothing in its body is required, and the company is filled in only when creating something or narrowing a look-up.
5. **The done-when is an automated acceptance run** (`BuddyAcceptanceTest`): fifteen tasks across staff, company admin and group owner, with nine changes confirmed and nine `buddy.plan.confirmed` audit events, each change checked in the database. The model is scripted; everything else is the real product. Real people repeat it on staging in the pilot.

## Consequences

- WhatsApp replies use the company's existing number and the 24-hour service window; no new provider.
- A staff member's message to the company number also appears in the shared inbox as before.
- The acceptance run found a real problem before release: the catalogue was missing inputs for actions whose schemas were shared, and changes asked for fields they don't allow; both are fixed.
