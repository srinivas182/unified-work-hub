# ADR-0016: Cloudflare for SaaS at the edge

- **Status:** Accepted
- **Accepted:** 2026-12-21 by product owner
- **Date:** 2026-12-21
- **Deciders:** Product owner, CTO/architect

## Context

Every company can have its own web address (Sprint 4), each address has to reach the right cell, and traffic needs protection from attacks before it reaches us. DigitalOcean (ADR-0010) has load balancers, but no web application firewall, no DDoS protection beyond the basics, and no managed HTTPS for customers' own domains.

## Decision

- **Cloudflare** sits in front of every cell: DNS, firewall (WAF), DDoS protection and bot management.
- **Cloudflare for SaaS (custom hostnames)** issues and renews HTTPS certificates for customers' own domains (Sprint 4).
- A **Cloudflare Worker** resolves each web address to a cell using a key-value table that the control plane publishes. The Worker forwards the request with a **signed tenant header** (`X-UWH-Tenant`: group, cell, web address, expiry; HMAC-SHA-256 with a key shared only between the Worker and the cell).
- Cells **only** accept tenant details from that header and reject requests without a valid one in production. Cells accept traffic only from Cloudflare (origin certificates and allow-listed ranges).
- Until the Cloudflare account exists, a small local edge (development only) signs the header the same way, so the cell code is identical.

## Alternatives considered

- **Caddy inside our cluster.** Open source and automatic HTTPS, but we would run and protect it ourselves, with no DDoS protection. Rejected.
- **Decide later.** Would have delayed the routing design that Sprint 4 depends on.

## Consequences

- A Cloudflare account is needed before staging goes live. Custom hostnames cost a monthly amount per hostname above the included allowance; this goes into package pricing.
- Traffic passes through Cloudflare. That is a transfer to an operator, so it goes in the POPIA operator register with its own safeguards (`docs/security/popia.md`).
