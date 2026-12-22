# Competitor review: Sprint 21A, Integrations

Checked 22 December 2026.

## What the leaders do

- **Zoho Books:**
  - Integrations sit in Settings, with Online Payments as their own section.
  - Mostly international gateways (Stripe, PayPal). Paystack and Paygate come as marketplace extensions.
  - South African users have asked for PayFast and Yoco for years.
- **Odoo:**
  - Odoo Online sends mail out of the box.
  - Your own mail server is set up under Settings → Technical in developer mode, with system parameters.
  - The forums are full of failed IMAP and SMTP setups.
- **Xero (SA):**
  - Stripe and GoCardless are built in.
  - PayFast, Yoco and SimplePay come through its app store.
- **monday.com and Bitrix24:** long integration marketplaces, mostly through Zapier-style connectors, with few local payment options.

## Gaps

- Local payment gateways are add-ons.
- Email set-up is technical, with no presets.
- No advice on which option suits you.
- Keys are saved before anyone knows whether they work.
- Platform settings need a developer.

## South African payments (published rates, checked by others in Nov–Dec 2026)

- **Paystack:** about 2.9% + R1 on a local card; automatic payout.
- **Ozow:** the cheapest; bank payments (instant EFT) at about 2%.
- **Payfast:** the most methods (18+), but the highest card rate (3.2% + R2).
- **Yoco:** cards only, so pair it with Ozow for bank payments.
- **Peach Payments:** strong for growing businesses and monthly billing.

## What we built

- One page with cards and plain words.
- Three steps (get your keys, paste, test), with the provider's dashboard linked.
- A real API test before saving.
- Presets for mail servers.
- "Our tip: one card option plus Ozow for bank payments".
- Group-wide or company-own connections.
- Platform keys in the HQ console with redirect addresses to copy.

## Still behind

- **Stripe-style one-click "Connect" (OAuth):** only where a provider offers it. The South African gateways mostly use keys.
- **Payment links and webhooks:** Sprint 22D.
- **Accounting sync:** Sprint 36.
