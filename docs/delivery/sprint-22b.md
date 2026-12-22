# Sprint 22B: Approval before sending, and the client's answer

- **Goal:** Big quotes get a second look, and the client says yes from their phone, online or on WhatsApp.
- **Status:** Done.
- **Done when:** A quote over the company's limit is approved before it goes out, the client gets it by email or WhatsApp, opens it, picks extras and accepts (or declines), and the deal is won.

Competitor review: [sprint-22b](competitor-reviews/sprint-22b-approval-and-acceptance.md). Previews: [previews/sprint-22b](previews/sprint-22b/). Decision: [ADR-0047](../adr/0047-quote-approval-sending-and-acceptance.md).

## Leader review (summary)

| Leaders do                                                                                                                                                                                                                                    | Their gap                                                                                                                            | We built                                                                                                                                                                                                                                                                  |
| --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| PandaDoc: approval workflows and e-signing (Business plan). Quotient: one-click accept, optional and multiple-choice items, opened tracking. Xero: accept or decline online. Zoho Billing: WhatsApp Accept/Decline buttons with paid credits. | Approval is a paid extra or missing and sits apart from other approvals; WhatsApp missing or extra; accepting doesn't move the deal. | Approval only above the company's limit, through "Who approves what"; email with PDF, WhatsApp with Accept and Call me, or a link; a phone-friendly page with optional extras and typed-name acceptance; opened/accepted/declined history; the deal is won automatically. |

## Delivered

- **API:**
  - approval limit per company; "send for approval" through Approvals; approved, sent back or cancelled comes back to the quote;
  - send by email (company's own connection, PDF attached), WhatsApp (buttons) or a link; sent quotes locked;
  - the client's page: view, PDF, accept (typed name, optional drawing, chosen extras), decline (reason); expired quotes refuse answers;
  - WhatsApp "Accept quote" only from the number it went to; "Call me";
  - history on the quote; notices to the writer; `QuoteAccepted` wins the deal in Sales;
  - quote PDF; optional lines.
- **Web:** status chip and banner; Send / Send for approval / Send again; the send dialog (email, WhatsApp, copy link); "What happened"; optional lines; the approval limit in Quote details and terms; status chips in the list; the client's quote page at `/q/…`.
- **Fixed from 22A:** quote changes now send the CSRF token like the rest of the app, and are blocked while seeing the app as someone else.

## Verified

- **API:** 8 feature tests: optional lines out of the total; email with PDF, lock, client opens (writer told once); approval from the limit, approved and sent; sent back to draft; accept with extras wins the deal at the new total; decline with reason; expired refuses; WhatsApp buttons only from the right number; empty quotes refused; other companies and groups get "not found".
- **Web:** sending by email from the dialog; send for approval; the CSRF header; the client adding an extra and accepting; a broken link explained.

## Rating (ease of use / against the leaders)

**9 / 9.**

- **Why:** approval happens only when it should, using rules people already set; the client answers on their phone in one step, by link or a WhatsApp button; and the sales board updates by itself.
- **Not 10:** there's no questions thread on the quote yet (clients reply by email or WhatsApp; a shared thread comes with the supplier threads in 23C), and the WhatsApp quote template needs approving once in Meta.
