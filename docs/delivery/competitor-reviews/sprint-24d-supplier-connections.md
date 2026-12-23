# Competitor review: supplier connections (Sprint 24D)

| Product / practice                   | What they do                                                                     | Gap for our customers                                                                                     |
| ------------------------------------ | -------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------- |
| Coupa (Supplier Portal, Enterprise)  | One API for POs, invoices and status across all Coupa buyers; cXML; free portal. | Enterprise-scale suppliers and paid subscription for the API; cXML onboarding is heavy for SA SMEs.       |
| ServiceTitan procurement integration | Supplier endpoints for accounts, pricing, stock and purchase orders.             | Built for large distributors with an integration team; US trades.                                         |
| SAP supplier portals (partners)      | POs, confirmations, deliveries, invoices synced to the ERP.                      | Add-ons per ERP; expensive; each buyer integrates separately.                                             |
| Webhook practice (OWASP, Stripe)     | HMAC with timestamp, replay window, per-endpoint secrets, rotation overlap.      | Widely skipped: about a third sign timestamps; under one in ten can rotate keys without downtime (ngrok). |

## What we built instead

- The supplier asks from the free portal; the company approves on Settings → Integrations; nothing happens before that.
- Key and signing secret shown once to the supplier, never to staff; stored hashed/encrypted.
- A small JSON API that uses the same rules as the portal: orders for that company only, answers, messages, invoices into the checked inbox.
- Stripe-style signed updates with event ids, 24-hour secret overlap on a new key, address checks before every send, retries for a day, self-pausing after 20 failures, and a plain-words delivery log with "Send again".
