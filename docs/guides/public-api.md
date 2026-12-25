# Public API guide

For partners and your own systems. Owners make keys and webhooks in **Settings → Developers** (switch on the Developers module first).

## 1. Make a key

- Choose a name, what it may do (scopes) and how long it lasts.
- Optionally list the IP addresses it may be used from.
- The key starts `uwh_live_` and is shown once.
- Each key:
  - works for one company;
  - acts with the permissions of the person who made it, never more;
  - stops if that person leaves.

## 2. Call the API

```bash
curl https://yourcompany.unifiedworkhub.co.za/api/v1/developers/me \
  -H "Authorization: Bearer uwh_live_…"

curl -X POST https://yourcompany.unifiedworkhub.co.za/api/v1/jobs \
  -H "Authorization: Bearer uwh_live_…" -H "Content-Type: application/json" \
  -d '{"title": "Install router at Soweto branch"}'
```

- **`company_id`:** leave it out. The key knows its company, and another company is refused.
- **Errors:** RFC 9457 problem details. The `detail` is plain text you can show people.
- **Key problems** answer 403 with one of these types:
  - `missing-scope`;
  - `not-in-public-api`;
  - `other-company`;
  - `address-not-allowed`;
  - `key-owner-left`.
- **Unknown, turned-off and expired keys** all answer 401.
- **Limit:** 300 requests a minute per key. Over the limit you get 429 with `Retry-After`.
- **OpenAPI file:** download it in Settings → Developers → API guide, or with the key from `GET /developers/openapi.json`.

| Scope           | Lets the key                                        |
| --------------- | --------------------------------------------------- |
| `work.read`     | See jobs, their history and job types               |
| `work.write`    | Create jobs, change them and add comments           |
| `clients.read`  | See clients and their contacts                      |
| `clients.write` | Add and update clients                              |
| `billing.read`  | See invoices and quotes and download invoice PDFs   |
| `developers.me` | Check the key and download the API file (always on) |

## 3. Receive webhooks

- **Events:**
  - `job.created`, `job.status_changed`, `job.closed`;
  - `invoice.issued`, `payment.received`, `quote.accepted`;
  - `ping` from "Send test".
- **The body:** `{ "id", "type", "created", "company_id", "data": { "object", "id", … } }`, with ids and statuses only. Fetch the details with your key.
- **Check `Uwh-Signature: t=<unix>,v1=<hex>`:**
  - work out HMAC-SHA256 of `t + "." + raw body` with your signing secret;
  - accept if any `v1` matches and `t` is within 5 minutes.
- **Repeats:** ignore an `Uwh-Event-Id` you've already handled.
- **Answer 2xx within 10 seconds.** Otherwise we retry for about a day, and after 20 failures in a row the webhook pauses until an owner turns it back on.
- **Changing the secret:** after you make a new secret, the old one also signs for 24 hours, so you can switch over without dropping messages.

Code to check signatures in Node.js, PHP and Python is in the app's API guide.
