# ADR-0057: Supplier connections: approved keys and signed updates

- **Status:** Accepted
- **Date:** 2026-12-23
- **Sprint:** 24D

## Context

The free supplier portal (23B) works for small suppliers. Bigger suppliers want orders in their own systems and to answer and invoice from there. Leaders (Coupa, ServiceTitan's procurement integration, SAP supplier portals) offer supplier APIs and cXML, but they're built for enterprise suppliers, need developer onboarding per buyer, and few webhook providers sign with timestamps or rotate secrets without downtime (ngrok's survey: about a third protect against replay; under one in ten can rotate keys with no downtime).

## Decision

1. **A connection per supplier per company** (`purchasing_supplier_connections`, RLS). The supplier asks in the portal ("Connect your system") or staff with `purchasing.supplier.manage` connect them on **Settings → Integrations → Supplier systems** (ADR-0043: every external connection lives there). Nothing works until the company approves; company owners and admins are told about each request.
2. **Keys the company approves, shown once to the supplier:** approval makes an API key (`uwh_sk_…`, stored as a SHA-256 hash, only the start shown to staff) and a signing secret (`whsec_…`, encrypted). The supplier sees both **once** in the portal (`Cache-Control: no-store`); staff never see them. "Make a new key" stops the old key at once and keeps the old signing secret valid for 24 hours.
3. **Supplier API** (`/api/v1/supplier-api`, `Authorization: Bearer`): read open or all orders for that company only, answer (accept/decline with a date), write about an order, send an invoice (into the 23C inbox and 23D checks). It reuses the portal's services, so rules are the same. Every failed key answers the same 401 (no account discovery). Rate-limited.
4. **Signed updates to their system:** new order, cancelled, goods received, messages, invoice accepted or not, questions. JSON with an event id; header `Uwh-Signature: t=<unix>,v1=<HMAC-SHA256("t.body")>` (one `v1` per secret during rotation), `Uwh-Event-Id`, `Uwh-Event-Type`. Sent from the queue with backoff for about a day (8 tries), no redirects, 10-second timeout. The address must be https on 443/8443 and resolve only to public addresses, checked when saved **and before each send** (DNS rebinding).
5. **Visible and recoverable:** each connection lists its recent updates with what went wrong in plain words and "Send again". After 20 failures in a row the connection pauses itself with a reason; the company can pause, turn back on or remove (which deletes the key and secrets).
6. **Assistant actions:** list connections, approve a request.

## Consequences

- Suppliers connect once per company with a key the company controls; small suppliers keep the portal.
- cXML/EDI aren't supported; JSON over HTTPS only. Catalogues and punch-out are out of scope.
- Secrets live encrypted with the app key; moving to a managed secrets store is tracked with the platform's key management work.
