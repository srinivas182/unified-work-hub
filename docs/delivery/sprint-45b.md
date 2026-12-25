# Sprint 45B: Public API and webhooks

- **Goal:** A partner connects through the public API.
- **Status:** Done.
  - Decision: [ADR-0128](../adr/0128-public-api-and-webhooks.md).
  - Guide: [public API guide](../guides/public-api.md).
  - Previews: [previews/sprint-45b](previews/sprint-45b/).

## Leader review

| Leader    | What they do                                                                     | Their gap                                                                      | What we built                                                                                       |
| --------- | -------------------------------------------------------------------------------- | ------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------- |
| Stripe    | Restricted keys with read, write or none per resource; expiry and IP allowlists. | Scopes named for developers; a key isn't tied to a person's access.            | Plain-word scopes with presets; each key acts with its maker's permissions, in one company.         |
| Xero      | OAuth only; 60 calls a minute and 5,000 a day per organisation; signed webhooks. | No simple key for your own system; tight limits.                               | Keys in three clicks; 300 requests a minute per key.                                                |
| ServiceM8 | API keys in Settings; webhooks retried for up to 72 hours.                       | A key can read and change everything; no scopes or activity.                   | Scopes, IP limits, expiry and 30 days of activity per key.                                          |
| HubSpot   | Private apps with scopes, token rotation and 30-day call logs.                   | Webhooks can't be changed by API; new legacy private apps closed October 2026. | Webhooks with a test send, delivery log, resend, pause after failures and a 24-hour secret overlap. |

Details in the [competitor review](competitor-reviews/sprint-45b-public-api.md).

## Built

- **Developers module** (Settings → Developers, owners and admins).
- **API keys:**
  - one company each, with scopes, expiry and optional IP addresses;
  - shown once and stored as a hash;
  - act with the maker's permissions;
  - 300 requests a minute;
  - activity list;
  - the audit log names the key.
- **Scopes as data:** `public_api` in each module's manifest opens routes for:
  - jobs (read and write);
  - clients (read and write);
  - invoices and quotes (read);
  - the key check.

  Everything else is refused.

- **Signed webhooks:**
  - six events;
  - thin payloads;
  - retries for about a day, with a pause after 20 failures in a row;
  - test send, 30-day log, resend, and a new secret with a 24-hour overlap.
- **The API guide in the app,** and a partner OpenAPI file generated from the full one and checked in CI.

## Verified

- **The done-when, end to end:** an owner makes a key and a webhook. The partner, with only the key:
  - checks it (`developers/me`);
  - creates a job (the company is filled in);
  - lists and reads jobs;
  - receives a `job.created` webhook whose signature checks with the secret.

  The audit log says "via API key “Sage sync”".

- **Keys stay in their lane:**
  - a missing scope is refused;
  - routes not open to keys (settings, `me`, people) are refused;
  - another company is refused;
  - unknown, expired and turned-off keys answer the same 401;
  - a key stops when its maker leaves or the module is switched off;
  - IP limits work;
  - the 301st request in a minute gets 429.
- **Webhooks:**
  - http and private addresses are refused;
  - the test send works;
  - after a new secret, messages carry two signatures;
  - a failed delivery resends;
  - 20 failures pause it, and turning it on clears that.
- **Cross-tenant:** another workspace sees no keys or webhooks, can't change them, and the key doesn't sign in there.
- **Checks:**

  | Check                                 | Result            |
  | ------------------------------------- | ----------------- |
  | API tests                             | 997 of 997 passed |
  | PHPStan level 8                       | 0 errors          |
  | Turbo build, typecheck, lint and test | 28 of 28          |
  | Formatting                            | Passed            |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **For owners:** "Read only", "Jobs in and out" or "Everything" in one tap. The key appears with a command to test it.
- **For partners:** a first call to copy, the scope table, signature checks in three languages and the OpenAPI file.
- **Safer than all four leaders:** a key can never see more than the person who made it.

## Still to come in Sprint 45

- **45C:** OneDrive and Google Drive, and single sign-on.
- **45D:** the SARS e-invoicing (Peppol) add-on, if SARS's rules are final.
