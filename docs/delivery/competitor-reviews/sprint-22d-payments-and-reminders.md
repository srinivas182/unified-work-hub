# Competitor review: Sprint 22D, payment links, who owes us, and polite reminders

## What the leaders do

- **Xero:** a "Pay now" button on online invoices through Stripe or GoCardless (not available in some countries), friendly reminders for upcoming or overdue invoices, and you see whether an invoice was opened, paid or is overdue. Paystack now connects to Xero through Stripe.
- **Paidnice / Chaser / Nagging Panda (Xero add-ons):** reminders, statements, late fees, payment plans and aged-debt dashboards, as separate paid apps.
- **Paystack invoices:** emailed invoices with a pay link that expires once paid; mark as paid when the customer pays offline.
- **Ozow, Netcash, iKhokha:** payment requests and reminders over WhatsApp with a pay link.

## Gaps

- Pay buttons, reminders and aged debt live in different apps, each with its own fee.
- Stripe-first: SA favourites such as Payfast need extra work.
- Reminders go by email; WhatsApp needs another product.
- Groups of companies need each company set up separately.

## What we build (22D)

- **The client's invoice page:** what's owed, "Pay with Paystack" or "Pay with Payfast" (whichever the company connected on the Integrations page), or EFT details with the invoice number as reference.
- **Paid means confirmed by the provider:** Paystack checked when the payer returns and by its signed webhook; Payfast by its signed notification that Payfast itself confirms. Only the exact amount counts.
- **Record EFT, cash or card payments by hand,** never more than is owed; remove one recorded by mistake.
- **"Who owes us":** unpaid invoices in columns by how late they are, the clients who owe most, and "Remind" on each.
- **Polite reminders on the days each company chooses** (3 days before, on the day, 7 and 14 days after by default), WhatsApp first, otherwise email, with a pay link. They stop the moment it's paid.
- **Send the invoice** by email with the PDF, by WhatsApp, or as a link.
