# Edge (Cloudflare Worker)

Routes every web address to its cell and adds the signed tenant header ([ADR-0016](../../docs/adr/0016-edge-cloudflare-for-saas.md), [header spec](../../docs/architecture/edge-header.md)).

- `*.<platform domain>` and customers' own domains: the address is looked up in Workers KV (published by the control plane). API calls go to the cell with `X-UWH-Tenant`. Everything else is the web app.
- `app.<platform domain>`: sign-up goes to the default cell; "find my workspace" goes to the control plane.
- `/internal/*` is never reachable through the edge.

```bash
pnpm --filter @uwh/edge test
```

Deployment waits for the Cloudflare account (see `wrangler.toml.example`).
