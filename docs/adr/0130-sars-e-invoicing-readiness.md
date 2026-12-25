# ADR-0130: SARS e-invoicing: readiness now, sending when the rules are final

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 45D
- **Builds on:** ADR-0089 (Peppol BIS Billing 3.0 UBL per invoice)

## Context

The plan says: "SARS e-invoicing (Peppol) add-on through an accredited provider, once SARS rules are final." As of 25 December 2026:

- SARS and National Treasury have confirmed mandatory e-invoicing on a Peppol-based five-corner model with a central tax hub.
- The Consultation Paper (17 August 2026) closed for comment on 16 October 2026.
- Draft regulations, final technical standards and provider accreditation are still to come.
- Published timelines put large taxpayers first, from about 2028, with phasing to the early 2030s.

So the rules aren't final. No accredited providers exist to integrate with yet.

## Decision

1. **No sending to SARS or an access point yet.** Building against unpublished rules would mean rework, and could mislead customers into thinking they're compliant.
2. **Readiness now:**
   - **Readiness view** (Invoices → E-invoicing): how many invoices in the last 30, 90 or 365 days are already valid Peppol BIS Billing 3.0 e-invoices, and what's missing, grouped by field with counts and links to the invoices.
   - **Download:** the ready invoices and credit notes of a period as UBL XML in a zip, with a list of what was left out and why.
   - **SARS status in plain words:** in config, so HQ can change it the day SARS publishes, without a release.
3. **When SARS publishes final rules:**
   - add the provider integration under Integrations (no manual steps for customers);
   - map any SA-specific fields;
   - switch the status to "Rules published".
   - This is tracked as a follow-up, not a gap of this sprint.

## Consequences

- **Customers fix data gaps now** (client references, credited invoices), so the switch-over is quiet.
- **No false claims of compliance.**
