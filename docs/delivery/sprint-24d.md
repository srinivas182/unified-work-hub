# Sprint 24D: Supplier connections

- **Goal:** Suppliers with their own systems get orders automatically and answer and invoice from there, with keys each company approves and updates they can trust.
- **Status:** Done.
- **Done when:** A supplier asks to connect in the portal; the company approves on Settings → Integrations; the supplier sees the key once; their system reads the order, accepts it and sends the invoice; our updates arrive signed, and a failed one can be sent again.

Competitor review: [sprint-24d](competitor-reviews/sprint-24d-supplier-connections.md). Previews: [previews/sprint-24d](previews/sprint-24d/). Decision: [ADR-0057](../adr/0057-supplier-connections.md).

## Leader review (summary)

| Leaders do                                                                                                   | Their gap                                                                                                                                   | We built                                                                                                                                                                                                                                 |
| ------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Coupa, ServiceTitan, SAP partner portals: supplier APIs or cXML for orders, confirmations, invoices, status. | Built for enterprise suppliers with paid APIs and per-buyer onboarding; most webhook senders skip timestamped signatures and safe rotation. | Request from the free portal, approval on Integrations, key shown once and never to staff, a small API with the portal's rules, Stripe-style signed updates with rotation overlap, address checks, retries, self-pause and "Send again". |

## Delivered

- **API:** supplier connections (requested, active, paused, removed) with hashed keys and encrypted secrets; approve, pause, turn on, remove; reveal once and new key from the portal; supplier API (orders, order, answer, messages, invoice); signed webhook deliveries with retries, address checks, failure counts and self-pause; delivery log and send again; portal services reused for the API; two assistant actions.
- **Web:** Supplier systems on Settings → Integrations (requests to approve with a banner at the top, status, key start, last used, failures, updates with "Send again", connect a supplier); "Connect your system" in the supplier portal (ask, key and secret once with copy buttons, new key, notes for their developer).

## Verified

- **API:** 4 feature tests: approval needed, key shown once and never to staff, bad and private addresses refused, other company can't approve; the API answers only for that company, answers, messages and invoices, the same 401 for any bad key and from another workspace; signed updates verified with the secret, two signatures after a new key, failures logged and sent again; self-pause after 20 failures, paused and removed connections stop everything. Full suite 558 passed; PHPStan level 8 clean.
- **Web:** 3 tests: approving and sending an update again; key and secret shown once; asking with a bad address explained.

## Rating (ease of use / against the leaders)

**9 / 9.**

- **Why:** a supplier connects in minutes from the portal they already use, the company stays in control with one approval, and every update is signed and visible with a way to fix it.
- **Not 10:** no cXML/EDI for suppliers that require it, and no sandbox for suppliers to test against before going live.
