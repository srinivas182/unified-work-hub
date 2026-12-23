# ADR-0070: Property pack (units, leases, repairs, inspections)

- **Status:** Accepted
- **Date:** 2026-12-24
- **Sprint:** 28A

## Context

Property managers juggle tenant WhatsApp messages, contractor quotes and owner approvals across phones and email. Even after tickets arrive, the follow-up still breaks up across personal WhatsApp chats and email threads. The Rental Housing Act asks for an ingoing inspection, signed, and a joint outgoing inspection that is compared to it before deposit deductions. Leaders (WeConnectU/RedRabbit, PayProp, Imfuna) cover parts of this: tickets, rent payments, side-by-side inspection reports.

## Decision

A new optional module, **Property** (`app/Modules/Property`, off by default; the property pack switches it on with the service desk):

1. **Units and leases.** A unit has an owner and an **approval limit**. A lease has dates, rent, deposit and a yearly increase. Reminders go to owners, admins and supervisors: renewal 90, 60 and 30 days before the end; a rent increase 30 days before each anniversary, with the new rent worked out; 14 days before the end, send the tenant their ingoing report; 7 days before, book the joint outgoing inspection. A small scheduler table (`property_lease_due`, ids and dates only, no RLS) works like `work_key_date_due`.
2. **Repairs on work orders.** The tenant's WhatsApp report becomes a ticket and a work order in the service desk, as before. On the work order the manager picks the unit (suggested from the tenant's cell number or the unit field) and a contractor. The contractor gets a private link, opened from WhatsApp, and quotes with photos. Up to the limit the quote is approved at once. Above it the owner gets a one-tap link, by email automatically and by WhatsApp from the manager's phone. The contractor marks the work fixed with an "after" photo, and the work order goes to done. That closes the ticket as fixed, and the tenant is asked to rate it (Sprint 25B). The contractor sees the tenant's contact details only after approval. Every step is written to the work order's history and the audit log.
3. **Inspections.** Ingoing and outgoing inspections go room by room, with a condition (good, fair, poor, broken), a note and photos per item. Each new inspection starts from a preset list of rooms. An outgoing inspection starts from the signed ingoing one: each item shows the move-in finding beside it, and anything worse is listed under "What changed". The agent signs first. The tenant then signs on the agent's phone or from a link in any browser. Once both have signed, the report is locked and can be printed or saved as a PDF from the page. The phone app saves an inspection done without signal and sends it once (`client_ref`).
4. **WhatsApp without templates.** Links go out as `wa.me` messages, ready to send from the manager's own WhatsApp, so nothing waits for Meta to approve templates. Owner approval also goes out by email automatically.

## Consequences

- A repair goes tenant → contractor → fixed → rated with no phone call. The one tap the manager still makes is sending the contractor's and owner's WhatsApp messages; sending these automatically waits for the approved WhatsApp templates (pending with Meta).
- Rent collection and trust accounting are not included; the pack says so and points to PayProp or the accounting system.
- Inspection reports are pages that can be printed or saved as PDF; a branded PDF file comes with the document templates work.
