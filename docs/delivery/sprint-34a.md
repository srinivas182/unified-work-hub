# Sprint 34A: Customer and supplier accounts, and ageing

- **Goal:** Who owes what and how late, and what we owe, agreeing with the books on any date.
- **Status:** Done. Decision: [ADR-0093](../adr/0093-customer-and-supplier-ageing.md). Previews: [previews/sprint-34a](previews/sprint-34a/).

## Leader review

| Leader               | What they do                                                | Their gap                                                                   | What we built                                                                                                        |
| -------------------- | ----------------------------------------------------------- | --------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- |
| Xero                 | Aged receivables and payables, by due date or invoice date. | Prepayments are left out; you tie the report to the balance sheet yourself. | "Agrees with Debtors in the books: R 105 500.00", with opening balances and journals listed when they're part of it. |
| Sage Accounting (SA) | Ageing reports and customer or supplier enquiries.          | Separate screens for the ageing and the account.                            | Click a customer: what's still open (with links) and their account from the books with a running balance.            |
| Our Billing (22D)    | "Who owes us" today.                                        | Only today, only customers, not tied to the books.                          | Any date, by due or invoice date, customers and suppliers, tied to Debtors and Creditors.                            |

Sources: Xero guide and help on aged receivables. Details in the [competitor review](competitor-reviews/sprint-34a-ageing.md).

## Built

- **Customers and Suppliers tabs** in Accounting:
  - as at any date; "From the due date" or "From the invoice date";
  - totals for not due yet, 1–30, 31–60, 61–90 and over 90 days (later buckets in warmer colours), and the total owed;
  - "Agrees with Debtors in the books", with opening balances or journals posted straight there listed underneath; an amber warning with the amount if anything doesn't agree;
  - each customer or supplier with their buckets, number of items and how late the oldest is;
  - **Download for Excel**.
- **A customer or supplier** opens in a panel: what's still open (number, dates, days late, part-paid amounts, link to the invoice) and their account from the books, from any date, with the amount brought forward and a running balance.
- The tab bar now fits on one line.

## Verified

- **Customers:** three invoices and a part payment age into 1–30, 31–60 and 61–90 by due date, and 31–60, 61–90 and over 90 by invoice date; the total equals Debtors in the books; on 30 September (before the payment) it still agrees.
- **A journal straight to Debtors** shows as its own line and the check still agrees. The CSV has the right columns and amounts.
- **Customer account:** brought forward R 1 150, then the invoice and the payment with running balances.
- **Before the books started:** an invoice from before shows as "no opening balance" until the opening balance is entered, then agrees with nothing extra.
- **Suppliers:** three supplier invoices less a R 500 bank payment age into not due, 1–30 and 31–60; the total equals Creditors; the supplier's account lists two invoices and the payment.
- **Access:** staff, finance in another company and other groups can't see ageing.
- **Web:** buckets, the agreement line, switching to invoice date, the customer panel with links and the account; the warning and the Excel link.

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

## Still to come

- VAT201 report (34B); statements and reminders (34C).
