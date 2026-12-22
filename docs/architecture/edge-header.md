# Signed tenant header (edge → cell)

> Status: **Accepted** with [ADR-0016](../adr/0016-edge-cloudflare-for-saas.md). Implemented in `apps/edge` (Cloudflare Worker) and `apps/api/app/Support/Tenancy/EdgeTenantHeader.php`.

The edge adds `X-UWH-Tenant` to every request it forwards to a cell. In production, cells reject requests without a valid header. That means a request that skips Cloudflare (and its firewall) never reaches a workspace.

## Format

```
v1.<payload>.<signature>
```

- `payload`: base64url (no padding) of compact JSON, with keys in this order: `{"g":"<group id>","h":"<web address, lower case>","c":"<cell id>","exp":<unix seconds>}`
- `signature`: base64url (no padding) of HMAC-SHA-256 over the ASCII string `v1.<payload>`, keyed with the edge key shared only by the Worker and the cell (`UWH_EDGE_KEY`).
- `exp`: at most 5 minutes ahead. The cell rejects expired headers and headers valid for longer than 5 minutes.

## Checks in the cell

1. The signature matches (constant-time comparison).
2. The header hasn't expired, and isn't valid for too long.
3. `h` equals the request's web address, `g` equals the group that address belongs to in the cell's own routing table, and `c` equals the cell's id (`UWH_CELL`).

Any failure gets the same 404 as an unknown address.

## Also stripped at the edge

The Worker deletes any `X-UWH-*` headers sent by the client before adding its own.

## Test vector

Both implementations test against this vector.

| Field             | Value                                                                                                                                                                             |
| ----------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Key               | `uwh-test-vector-key-0123456789abcdef`                                                                                                                                            |
| Group (`g`)       | `0190f5a8-0000-7000-8000-000000000001`                                                                                                                                            |
| Web address (`h`) | `ekasi.uwh.example`                                                                                                                                                               |
| Cell (`c`)        | `za-1`                                                                                                                                                                            |
| Expires (`exp`)   | `1893456000`                                                                                                                                                                      |
| Header            | `v1.eyJnIjoiMDE5MGY1YTgtMDAwMC03MDAwLTgwMDAtMDAwMDAwMDAwMDAxIiwiaCI6ImVrYXNpLnV3aC5leGFtcGxlIiwiYyI6InphLTEiLCJleHAiOjE4OTM0NTYwMDB9.82EbaTJ0OnzNxrbQYEfXJo0lAZTyBWMZlx0UciLuGZw` |
