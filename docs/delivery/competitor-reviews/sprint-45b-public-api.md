# Competitor review: Sprint 45B, public API and webhooks

Researched on 25 December 2026, from Stripe, Xero, ServiceM8 and HubSpot developer documentation.

## Stripe

- **What they do:** restricted keys where each resource is set to read, write or none; the recommended key type. Also expiry, IP allowlists and rotation, and per-webhook signing secrets.
- **Their gap:** built for developers. Scopes are named after API resources, and a key isn't tied to a person's own access.

## Xero

- **What they do:** OAuth apps only. 60 calls a minute and 5,000 a day per organisation (1,000 on the starter tier), 5 at a time. Webhooks are signed with HMAC-SHA256.
- **Their gap:** no simple key for a company's own system, and tight limits for busy syncs.

## ServiceM8

- **What they do:** API keys made in Settings → API Keys, sent in an `X-API-Key` header. Webhooks are retried for up to 72 hours.
- **Their gap:** a key can read and change all of the account's data. No scopes, IP limits or per-key activity.

## HubSpot

- **What they do:** private apps with chosen scopes. Token rotation keeps the old token for 7 days, and the last 30 days of calls are logged. Webhooks are set in the app's settings.
- **Their gap:**
  - webhook subscriptions can't be changed through the API;
  - new legacy private apps can't be made after October 2026;
  - only super admins can manage them.

## What we built and why

- **Keys an owner understands:** scopes in plain words, grouped by module, with three presets ("Read only", "Jobs in and out", "Everything"). Switched-off modules can't be picked.
- **Safer than a shared key:** each key is for one company, acts with its maker's permissions and stops when they leave. It can be limited to IP addresses and set to expire. It is shown once and kept as a hash, and the audit log names it.
- **See what a key does:** 30 days of activity, showing each call and its answer.
- **Webhooks you can trust and fix:** signed messages, a 24-hour overlap when the secret changes, and retries for about a day. After 20 failures in a row we pause and say why. There is a test send, a delivery log with the payload, and resend.
- **Thin events:** ids and statuses only, so a leaked log holds no personal details.
- **Docs in the app:** a first call to copy, what each scope opens, signature checks in Node.js, PHP and Python, and an OpenAPI file of just what keys can reach.

## Gaps we closed in this sprint

- **IP allowlists** (Stripe), **per-key activity** (HubSpot) and **scopes no wider than the maker's own access** (none of the four do this).

## Planned, not a gap of this sprint

- **OAuth apps for a marketplace,** for partners that serve many customers (ADR-0019 "later").
- **Write scopes for invoices** (create and send), after the accountant review of AI-free invoice creation by partners.
