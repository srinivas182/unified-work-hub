# ADR-0166: Made-up addresses are never emailed; test servers show those emails instead

- Status: accepted (owner's decision, 2 January 2027)

## Context

Sample people on the test server use made-up addresses (`@example.invalid`). With Brevo connected, invitations, password resets, quotes and signing codes to them would bounce, and repeated bounces damage the sending reputation (and can suspend the account). Testers still need to follow those emails.

## Decision

- `ReservedAddressGuard` runs first on every outgoing email, everywhere: recipients at reserved names (`.invalid`, `.test`, `.example`, `.localhost`, `example.com/.net/.org`, RFC 2606 and 6761) are dropped and logged; an email left with nobody isn't sent. Real addresses are untouched.
- On a test server (the fixed two-step code is set, never production), the workspace keeps a copy of each such email for 7 days. **Settings → Test emails** (owners and group admins, test servers only) lists them with the links and codes picked out, so testers can follow invitations, resets and signing codes for sample people.
- `/me` says `test_server`, which also hides the page everywhere else.

## Consequences

- Copies include sign-in links for sample accounts; they exist only on test servers, only for made-up addresses, and only for owners and admins of that workspace.
