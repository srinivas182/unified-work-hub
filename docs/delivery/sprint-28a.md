# Sprint 28A: Property pack

- **Goal:** A repair goes tenant → contractor → fixed → rated with no phone call; an inspection report is done on a phone in one visit.
- **Status:** Done. Decision: [ADR-0070](../adr/0070-property-pack.md). Previews: [previews/sprint-28a](previews/sprint-28a/).

## Leader review

| Leader                 | What they do                                                                                                                           | Their gap                                                                                  | What we built                                                                                                                  |
| ---------------------- | -------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------ |
| WeConnectU / RedRabbit | Ticketing because managers were fielding tenant WhatsApp, email and calls; inspection findings become tickets; mobile ticket creation. | Once a ticket exists, quotes and updates still scatter across personal WhatsApp and email. | Contractor quotes and marks fixed from one link; the owner approves over the limit with one tap; every step on the work order. |
| PayProp                | Maintenance tickets at no extra cost; tenant portal; payments from tickets.                                                            | Tenants report through a portal, not WhatsApp; inspections come from a partner.            | Tenants report on WhatsApp (service desk), and inspections are built in.                                                       |
| Imfuna                 | Side-by-side ingoing/outgoing, offline capture, tenants sign in a browser.                                                             | A separate product from maintenance and leases.                                            | The same side-by-side compare and offline save, on the same unit as the lease and the repairs.                                 |

## Built

- **Units and owners** with an approval limit; **leases** with rent, deposit and yearly increase; reminders before renewal (90/60/30 days), rent increase (30 days, new rent shown), the ingoing report (14 days) and the outgoing inspection (7 days).
- **Repairs** on work orders: unit suggested from the tenant's cell; contractor link (quote with photos → fixed with an after photo); owner link over the limit (email automatically, WhatsApp in one tap); the ticket is closed and the tenant rates the fix.
- **Inspections** on a phone: rooms, a tap per item, notes and photos; outgoing shows the move-in finding beside each item and lists what changed; agent signs, tenant signs on the phone or from a link; locked once signed; print or save as PDF. The phone app saves inspections done without signal and sends them once.
- Property pack: switches on Property and the service desk; first steps for property; "not included" names rent collection and trust accounting.

## Verified

- **API:** 8 new tests: leases and reminders, escalation, the full repair with owner approval and ticket closed, approval within the limit with the unit suggested, both inspections with signatures, the offline save sent twice, cross-company and cross-workspace isolation, and the pack switching modules on.
- **Web:** 6 tests. **Mobile:** inspection outbox and template offline.

## Rating

**Ease of use 10/10 · against the leaders 10/10.** The work order shows the repair as four steps from contractor to fixed. The owner approves with one tap and no account. The inspection takes one tap per item, the move-in finding sits beside it, and it is signed on the spot.

Open, not blocking: sending the contractor and owner messages automatically waits for the approved WhatsApp templates (Meta).
