# ADR-0050: Purchase requests, purchase orders and goods received

- **Status:** Accepted
- **Date:** 2026-12-23
- **Sprint:** 23A

## Context

Staff buy things every week: parts, cable, toner. Small businesses track this on WhatsApp and paper, and the leaders sell approvals and receiving as add-ons. Sprint 23 needs requests, approval, orders and goods received before suppliers (23B), supplier invoices (23C) and checks (23D).

## Decision

1. **A new Purchasing module**, with permissions to ask (everyone), see all, order, receive goods (staff by default) and change settings.
2. **Asking from the phone:** a photo (camera, JPG/PNG/WebP/HEIC or PDF, up to 10 MB, checked by real content type), lines, supplier, needed-by date, job and reason. "Fill in from the photo" sends only that photo to the AI (`DocumentReader`, new in `Support/Ai`); it suggests the title, supplier and lines and never invents a price. The person checks and asks in one tap.
3. **Approval uses the group's approval rules** (`ApprovalRequests`, subject type `purchase`), so the right person approves by amount. Each company can approve small amounts straight away (`approve_below_minor`). Declined requests can be changed and asked again. Approvals link back to the request and its photos.
4. **Orders:** one tap turns an approved request into a draft purchase order with its lines, supplier, job, delivery address and terms. Orders are sent by email with the PDF (through the company's own email connection), or marked sent after the buyer shares the PDF. Cancelling an order puts its request back to "approved".
5. **Goods received:** each delivery records what came per line, never more than is still to come, anything wrong, and photos of the delivery note. The order shows part arrived or all arrived. An order that arrived in part can be closed with a reason.
6. **Shared pieces moved to Support** so modules don't copy them: `Support/Money/Vat` (VAT maths), `Support/Documents/PaperPdf` (one paper layout for quotes, invoices and orders) and `Support/Mail/DocumentEmail`. Billing publishes `BusinessDirectory` (legal name, VAT position) for other modules' paper.
7. **Published events:** `PurchaseOrderSent` (money committed) and `GoodsReceived` (value received, job). Later sprints use them for job costs (24C) and three-way matching (23D).
8. **The person who asked is told** when it's approved, declined, ordered and arrived.

## Consequences

- The supplier is typed on each order until group-shared suppliers arrive in 23B. 23B adds the link where the supplier confirms the order.
- Phone: the web pages are built for phones, and the phone app has "Ask to buy" with the camera (expo-image-picker).
