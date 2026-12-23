# Sprint 23B: Suppliers shared by the group, and a free supplier portal

- **Goal:** One supplier list for every company in the group, and suppliers answer orders, ask questions and send documents from a link, free.
- **Status:** Done.
- **Done when:** Julocode orders from the supplier Ekasi already uses; the supplier opens the order email link, sees both companies' orders, accepts one with a delivery date and asks a question; the buyer sees the answer and replies.

Competitor review: [sprint-23b](competitor-reviews/sprint-23b-suppliers-and-portal.md). Previews: [previews/sprint-23b](previews/sprint-23b/). Decision: [ADR-0051](../adr/0051-group-suppliers-and-supplier-portal.md).

## Leader review (summary)

| Leaders do                                                                                                                                                                            | Their gap                                                                                                                    | We built                                                                                                                                                                                                                                                                      |
| ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Zoho vendor portal: accept or decline POs, upload invoices, comment (supplier signs up). Xero: contacts per organisation, no portal (add-ons). Precoro and Coupa: enterprise portals. | Suppliers duplicated per company; sign-up and passwords put small suppliers off; no B-BBEE or tax clearance expiry tracking. | One group supplier list with spend, open orders and document status; suppliers added automatically from orders; a free portal from the email link with every group order, accept with a date or decline with a reason, messages, documents and details (bank details locked). |

## Delivered

- **API:**
  - group-wide suppliers, with duplicate warnings and a name search for people asking to buy;
  - documents with expiry status;
  - suppliers linked or added when an order is emailed;
  - the order email carries a portal button;
  - the supplier portal: home, order, PDF, accept or decline, messages, details, documents;
  - staff messages emailed with a Reply link;
  - notifications to the buyer and the person who asked;
  - a new permission `purchasing.supplier.manage`.
- **Web:**
  - a Suppliers tab and supplier page (details, documents, orders, copy a portal link);
  - a supplier picker on Ask to buy and on orders;
  - the supplier's answer and messages on the order;
  - the portal pages, built for phones.

## Verified

- **API:** 5 feature tests:
  - one record for the group, duplicates, names for people asking, another workspace kept out;
  - supplier added when an order is emailed, both companies' orders in the portal, accept with a date, decline needing a reason, no change after goods arrive;
  - messages both ways with emails and notifications;
  - documents and expiry status, detail changes, bad and old links refused;
  - each supplier sees only their own orders.
- **Web:** 3 tests: the portal list, accepting and declining, and the duplicate warning.

## Rating (ease of use / against the leaders)

**9 / 9.**

- **Why:** suppliers answer from the email with no account; the group keeps one list with SA compliance at a glance.
- **Not 10:** the portal doesn't take invoices yet (23C), and there are no reminders before documents run out.
