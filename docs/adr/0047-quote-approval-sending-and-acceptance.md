# ADR-0047: Quote approval, sending, and the client's answer

- **Status:** Accepted
- **Date:** 2026-12-23
- **Sprint:** 22B

## Context

A quote has to reach the client and come back with a yes or no, without a separate e-signature subscription, and big quotes need a second pair of eyes first. Companies already set "Who approves what" (Approvals module), and many clients live on WhatsApp.

## Decision

1. **Statuses:** draft → (awaiting approval → approved) → sent → accepted or declined. "Expired" is worked out from "valid until" while a sent quote waits. Only drafts can be changed; anything else is duplicated to make a new version. The status column was widened to 20 characters (expand-only change).
2. **When approval is needed is Billing's setting; who approves is Approvals'.** Each company sets "Quotes from R… need approval" (`quote_approval_from_minor`, empty means never). Such a quote is sent through `ApprovalRequests::askFor` as type `quote` with its total, so the group's rules by amount apply. Billing listens for `ApprovalDecided`: approved → ready to send; rejected or cancelled → back to draft. The writer is told either way.
3. **Sending** makes a personal link each time (`billing_quote_links`, only the SHA-256 of a 48-character token is stored):
   - **email** through the company's own connection (`CompanyMail`), with the PDF attached;
   - **WhatsApp** through `WhatsAppActions`, with "Accept quote" and "Call me" buttons (Meta-approved template `uwh_quote` outside the 24-hour window);
   - **link** to copy.
     A quote must have a client name and at least one line before it goes out.
4. **The client's page** (`/q/{token}`, public, the link is the only key, rate-limited) shows the quote, lets them tick optional lines, and accept with their typed name (a drawing is optional) under an ECT Act notice, or decline with a reason. Accepting records the name, time, IP and channel, recounts the totals with the chosen extras, and locks the quote.
5. **WhatsApp "Accept quote"** counts only from the number the quote was sent to, and accepts the quote as it stands (no extras). "Call me" tells the writer.
6. **Optional lines** (`optional`, `selected` on lines) are left out of the total until chosen; duplicates start with none chosen.
7. **History** (`billing_quote_events`) records submitted, approved, sent back, sent, link made, opened (first time), accepted, declined and "call me"; it shows on the quote. The writer gets a notice for each (opened by push only); push messages never name the client.
8. **`QuoteAccepted` is published.** Sales listens and wins the quote's deal at the accepted total.
9. **PDFs** are rendered by Billing with dompdf (no remote fetches, no scripts), for the email, the client page and staff.

## Consequences

- No separate e-signature product is needed for quotes; Documents (ADR-0025) stays the tool for contracts that need an emailed one-time code.
- A quote accepted on WhatsApp has no typed name; the client's name on the quote and their number stand in for it, which is recorded.
- 22C turns accepted quotes into invoices.
