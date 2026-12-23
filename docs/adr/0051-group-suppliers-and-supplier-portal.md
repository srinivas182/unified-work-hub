# ADR-0051: Suppliers shared by the group, and a free supplier portal

- **Status:** Accepted
- **Date:** 2026-12-23
- **Sprint:** 23B

## Context

In 23A the supplier was typed on each order. Groups buy from the same suppliers in several companies. Suppliers want to see orders and answer them without phoning, and SA buyers need suppliers' B-BBEE certificates and tax clearance on file.

## Decision

1. **One supplier record per group** (`purchasing_suppliers`, RLS on the group, no company). It records which companies use the supplier. Anyone allowed to manage suppliers in any company of the group can keep the record up to date (new permission `purchasing.supplier.manage`), and changes are audited. Requesters see names only, through a search, to pick the supplier.
2. **Duplicates:** adding a supplier with the same VAT number or email answers 409 with the existing record; "add anyway" is possible.
3. **Suppliers fill themselves in:** emailing an order links the order to the matching supplier (by email, VAT number, then name) or adds a new one. Picking a supplier on a request or order copies their details onto it.
4. **Documents:** B-BBEE certificate, tax clearance, company registration or another document, each with an expiry date. Each one shows as valid, runs out within 30 days, expired or missing. Files are private, behind 5-minute signed links.
5. **The supplier portal (free, no account):** each order email has a private link (48 random characters, hash stored, valid 90 days). It shows the supplier every order from every company in the group. The supplier can:
   - accept an order with a delivery date, or decline it with a reason (until goods arrive);
   - write to the company about an order;
   - download the PDF;
   - send documents;
   - update their contact details.

   They can't change bank details there (verified bank changes come in 23D). Buyers can also copy a link to send themselves.

6. **Messages both ways on each order:** staff write on the order and the supplier gets an email with a Reply button into the portal. Supplier answers and messages notify the buyer and the person who asked.

## Consequences

- 23C adds supplier invoices (the portal will take an invoice against an order) and 23D adds bank-detail verification.
- Reminders before documents run out can be added on the same expiry dates later.
