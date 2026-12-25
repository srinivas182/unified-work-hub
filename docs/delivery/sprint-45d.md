# Sprint 45D: SARS e-invoicing (Peppol)

- **Goal:** The SARS e-invoicing add-on, "once SARS rules are final".
- **Status:** Done as readiness.
  - SARS's rules aren't final, so sending waits for them.
  - Decision: [ADR-0130](../adr/0130-sars-e-invoicing-readiness.md).
  - Previews: [previews/sprint-45d](previews/sprint-45d/).

## Where SARS stands (checked 25 December 2026)

- **Decided:** mandatory e-invoicing on a Peppol-based model.
- **Consultation:** closed 16 October 2026.
- **Still to come:** regulations, standards and provider accreditation.
- **Timing:** large businesses are expected first, from about 2028.

## Leader review

| Leader                     | What they do                                              | Their gap                                                               | What we built                                                                                       |
| -------------------------- | --------------------------------------------------------- | ----------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------- |
| Global e-invoice providers | Guidance, and connections once a country's mandate starts | They don't show a small business which of its invoices would fail today | A readiness percentage, fixes grouped with counts and links, and a UBL XML export of the ready ones |

Details in the [competitor review](competitor-reviews/sprint-45d-e-invoicing.md).

## Built

- **Invoices → E-invoicing:**
  - SARS's status in plain words (set in config, so HQ can change it without a release);
  - how ready invoices are over 30, 90 or 365 days;
  - "fix these first", grouped by what's missing;
  - a zip of the ready invoices and credit notes as UBL XML, with a list of what was left out.

## Verified

- **Readiness:** four invoices, two ready, gives 50%. The client's reference is the top fix, with its invoices listed. SARS's status says "Not required yet".
- **Export:** the zip has the ready invoice as EN 16931 UBL and a "Not ready.csv" naming the other.
- **Access:** people in another company, and other workspaces, are refused.
- **Checks:**

  | Check                                 | Result              |
  | ------------------------------------- | ------------------- |
  | API tests                             | 1012 of 1012 passed |
  | PHPStan level 8                       | 0 errors            |
  | Turbo build, typecheck, lint and test | 28 of 28            |
  | Formatting                            | Passed              |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **For owners:** one number and a short list of fixes, and no false promise of compliance.

## Planned (waits for SARS)

- **Sending through an accredited provider,** under Integrations, as soon as SARS publishes final rules.

## Sprint 45 complete

- **45A** starter templates batch 2.
- **45B** public API and webhooks.
- **45C** OneDrive, Google Drive and single sign-on.
- **45D** e-invoicing readiness.
- **Done-when:**
  - all 15 industries available: met (16);
  - a partner connects through the public API: met.
