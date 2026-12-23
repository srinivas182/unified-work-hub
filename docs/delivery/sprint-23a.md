# Sprint 23A: Purchase requests from the phone, purchase orders, goods received

- **Goal:** Anyone can ask to buy something from their phone with a photo; it's approved by the right person, ordered in one tap, and ticked off when it arrives.
- **Status:** Done.
- **Done when:** A technician photographs what's needed and asks; the supervisor approves; the buyer makes and emails the order; the technician records what arrived.

Competitor review: [sprint-23a](competitor-reviews/sprint-23a-purchase-requests.md). Previews: [previews/sprint-23a](previews/sprint-23a/). Decision: [ADR-0050](../adr/0050-purchase-requests-orders-and-goods-received.md).

## Leader review (summary)

| Leaders do                                                                                                                                                                                                                                 | Their gap                                                                                                        | We built                                                                                                                                                                                                                                                                  |
| ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Zoho: multi-level PO approvals, partial receipts, a separate procurement app. Xero: approvals and matching through add-ons (ApprovalMax, Precoro). Precoro: photo of the delivery note matched to the order. ProSpend: mobile PO requests. | Separate apps and fees; requests are typed forms; receiving is desk work later; small amounts wait for approval. | Ask with a photo the AI reads (never guessing prices); the group's approval rules plus "approve under R x"; one tap to the order, emailed with the PDF; "the goods arrived" in one tap at the door with the delivery note photo; the person who asked hears at each step. |

## Delivered

- **API (Purchasing module):**
  - requests with lines, photos, supplier, job and reason, sent for approval in one call;
  - photos stored privately behind 5-minute signed links;
  - AI reading of a photo;
  - automatic approval under a company limit;
  - declined requests can be changed and asked again;
  - one-tap orders from approved requests;
  - orders emailed with a PDF, or marked sent;
  - deliveries per line with problems and photos, never more than ordered;
  - close a short order; cancel puts the request back to approved;
  - `PurchaseOrderSent` and `GoodsReceived` published;
  - news to the person who asked.
- **Shared:** VAT maths, the paper PDF layout and the document email moved to `Support`. Billing publishes `BusinessDirectory`. AI `DocumentReader` reads photos and PDFs.
- **Approvals:** link back to the request and its photos.
- **Web:** Purchases (ready to order, my requests, all, orders with a progress bar), Ask to buy (phone-first, camera, Fill in from the photo), the request page with its steps, the order page (edit, send, the goods arrived, deliveries), and Purchasing settings.
- **Phone app:** Purchases and Ask to buy with the camera.

## Verified

- **API:** 7 feature tests:
  - the whole path from photo to approved, ordered and emailed with the PDF;
  - the photo suggestion, which never invents a price, and someone else's photo refused;
  - automatic approval, and declined then asked again;
  - deliveries in parts, never more than ordered, with news at each step;
  - close and cancel rules;
  - signed photo links, inline only for images;
  - other people, companies and workspaces kept out.
- **Web:** 6 tests: photo to request in one tap, the buyer's count, receiving with a problem, steps and sums, and the approval link.
- **Phone app:** 3 tests.

## Rating (ease of use / against the leaders)

**9 / 9.**

- **Why:** asking takes a photo and one tap, approval follows the rules the group already set, and receiving at the door is one tap.
- **Not 10:** suppliers are typed on each order until 23B, and the supplier can't confirm the order through a link yet (23B).
