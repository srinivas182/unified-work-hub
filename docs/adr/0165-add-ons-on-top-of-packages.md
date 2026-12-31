# ADR-0165: Add-ons on top of packages

- Status: accepted (owner's request, 31 December 2026)
- Extends ADR-0076 (paying for packages) and ADR-0163 (card provider choice).

## Context

Packages bundle modules. The owner wants HQ to sell extras on top, such as payroll for a Starter customer, and to change prices later without a release.

## Decision

- **HQ → Packages → Add-ons**: each add-on has a key, name, words, a price a month before VAT, charged **per person** (the subscription's people) or as **one price**, and optionally the part of the hub it switches on. Draft → On sale → Not sold any more. A new price applies from each customer's next charge. Once customers have one, how it's charged and what it switches on can't change (make a new add-on instead).
- **Settings → Your package → Add-ons** (owners and admins): add or remove. An add-on whose part of the hub is already in the package shows "In your package".
  - On a trial, or before paying: on straight away; paid with the package from the first payment.
  - When paying: the days left this month are charged now (saved card, or the provider's page), and it's on once paid.
  - Removing while paying keeps it until the next charge (already paid for), then it's off the bill and switched off.
- Invoices show each add-on as its own line ("Add-on: Payroll for 5 people, 10 Feb to 9 Mar 2027"). The modules an add-on switches on are pushed to the cell with the package's (no deploy).
- Sample add-ons for testing (server job `sample-packages`): Payroll R39 a person, Accounting R29 a person, Priority support R499 a month.

## Consequences

- Storage add-ons need storage limits first; not offered.
- Lowering a flat add-on's quantity applies straight away (no refund for the days left).
