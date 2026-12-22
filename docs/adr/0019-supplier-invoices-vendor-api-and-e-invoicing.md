# ADR-0019: Supplier invoices, vendor API and e-invoicing

- **Status:** Accepted
- **Accepted:** 2026-12-21 by product owner
- **Date:** 2026-12-21
- **Deciders:** Product owner, CTO/architect

## Context

Companies in a group buy from suppliers. Those suppliers bill from their own systems: accounting tools, billing platforms, or plain email. Muzi's example: Julocode buys a SaaS service from MCS. MCS's billing platform should be able to send its invoice to Gatsheni's workspace. The workspace routes it to Julocode, and Julocode's finance workflow runs. Any query, approval or payment goes back to MCS automatically.

Suppliers won't change how they bill for one customer, so intake has to fit what they already do. South Africa is also moving towards compulsory structured e-invoicing on a Peppol-based network. SARS published a consultation paper in August 2026; it isn't compulsory yet, and SARS will accredit the providers who may connect.

## Decision

**1. Intake channels, easiest for the supplier first**

- **Hosted invoice address per company**, included in every package (for example `julocode@invoices.<platform domain>`). No mailbox to set up. Mail arrives through an inbound email provider and starts the company's invoice workflow.
- A company can keep its own address and **forward** it to ours, or **connect its Microsoft 365 or Google mailbox** (the email channel, already planned). All routes lead to the same workflow.
- **Supplier portal:** suppliers join free as guests. They can upload invoices, see their status and answer queries.
- **Vendor API and webhooks** for suppliers with their own platform (see 3).
- **Peppol** later, as an add-on (see 4).

**2. Processing**

- AI reads the invoice (supplier, amounts, VAT, due date, references). It only drafts; a permitted person confirms (ADR-0011).
- Routing rules choose the company by the address used, order number, the company's VAT number on the invoice, or a supplier rule. Then the company's invoice workflow runs. Workflows are data (ADR-0008).
- Each invoice has **one thread with the supplier**. Messages go back through the channel the invoice came in (email reply, portal message or webhook), and answers return to the same thread.
- One **supplier record is shared across the group**. Each company has its own relationship with it.

**3. Vendor API**

- **One public, versioned API for the whole platform**, with one set of developer docs. Customers never get their own API.
- **The connection is unique per company.** Each company has a supplier connection page with a link it can share. A vendor registers there, and the company approves the connection. The vendor then gets **its own key**, scoped to submitting invoices to that company and reading the status of its own invoices.
- Status updates (received, query raised, approved, rejected, paid) are sent to the vendor's webhook address, signed. Every call is logged, retries are safe, and the company can revoke a connection at any time.
- Third-party apps (a marketplace) can come later on the same API, using standard OAuth consent.

**4. E-invoicing (Peppol)**

- **Now:** invoice data in the accounting module follows the Peppol / EN 16931 structure (VAT lines, party identifiers, references), so connecting later needs no data migration.
- **When SARS finalises its rules:** connect through an **accredited Peppol provider's API** to send and receive. We don't certify ourselves at first.
- **Later, if volume justifies it:** consider becoming an accredited provider ourselves.
- Sold as an **add-on**: received and sent e-invoices, included in higher packages, with a per-document fee above an allowance.

**5. Fraud and safety (non-negotiable)**

- Changing a supplier's bank details needs verification and a second person's approval. Payments go only to verified details.
- Duplicate invoices are detected and flagged.
- Supplier keys can't read anything beyond their own invoices. Cross-tenant tests cover every supplier endpoint.

## Alternatives considered

- **Only a supplier portal.** Asks every supplier to log in to one more site. Rejected as the only channel; kept as one channel.
- **A separate API per customer.** Impossible to maintain and secure. Rejected.
- **Becoming a Peppol provider from the start.** Heavy certification and audit for a rule that isn't final yet. Deferred.

## Consequences

- Sprint plan: invoice inbox, routing, supplier thread and fraud checks in **Sprint 23**; vendor API and webhooks in **Sprint 24**; Peppol-ready invoice data in **Sprint 32**; the Peppol add-on in **Sprint 45** (once SARS rules are final).
- We need an inbound email provider (for example Postmark, SES or Mailgun inbound). It goes in the POPIA operator register.
- MCS is the pilot supplier for the vendor API.
