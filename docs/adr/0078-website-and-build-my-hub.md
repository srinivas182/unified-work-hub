# ADR-0078: Website and "build my hub"

- **Status:** Accepted
- **Date:** 2026-12-24
- **Sprint:** 30A

## Context

Visitors need to see the product working before they hand over an email. Leaders use click-through product tours (Navattic and similar); Trainual reported a 450% lift in trial sign-ups when an interactive demo replaced a video. But a tour is a recording, not the visitor's own business.

## Decision

1. **The website lives on the shared address** (`app.<domain>`, with `www` pointed there at the edge): home, "build my hub", sign-up and finding a workspace. Pages load lazily so workspaces don't carry them. Prices come from HQ: the platform feed carries the published packages (`website.packages`), and cells pick them up with the keys every ten minutes.
2. **"Build my hub" makes a real workspace with no email**:
   - `POST /website/demo` takes a few sentences.
   - It's limited to 5 an hour per address, and a hidden field turns bots away.
   - The demo owner signs in with a handoff code and goes straight to `/setup?from=sign-up`. There the setup is suggested from their words, and nothing changes until they apply it (ADR-0011).
3. **Keeping it**: the visitor adds a name, email and password, and confirms the email by link. The hub is then theirs, with everything kept, and the getting-started tips begin. The reply never says whether the email already has an account.
4. **Hubs nobody keeps are paused after three days** (`setup:pause-demos`, 03:10). Demo hubs hold no personal data. The only text is the business description.

## Consequences

- Demo hubs count as workspaces in HQ and start the free trial like any sign-up.
- Pointing `www` and the bare domain at the shared address is an edge (DNS) step for launch.
