# ADR-0075: Self sign-up and free trial

- **Status:** Accepted
- **Date:** 2026-12-24
- **Sprint:** 29B

## Context

Sign-up has existed since Sprint 3, but every workspace still needed someone at HQ to give it a package, and a new owner landed in an empty hub. Leaders let people start alone with no card (monday.com 14 days, Zoho One 30 days, Odoo 15 days), but none builds the workspace from what the business says it does, and their nudges are generic.

## Decision

1. **One switch in HQ** (Sign-ups page): the free trial and quick sign-up, the package new businesses try, and the package they move to when it ends. Turning it on needs both packages, so nobody is left without one. Saving sends `signup.trial` and `signup.trial_days` to every cell with the platform keys. There are no server files or commands. It is off until HQ turns it on; it opens at launch.
2. **The trial starts by itself.** When a cell reports a workspace the directory hasn't seen (`ControlPlane\Events\CustomerAdded`, raised after commit), HQ subscribes it to the trial package with status `trial` and the trial end date. It needs no card. The package reaches the cell at once (ADR-0074). A daily HQ job (00:20) moves sign-up trials that ended before today to the after-trial package. Their data is kept, and modules outside that package lock.
3. **Sign-up asks about the business first.** Step 1 is the business name and a few optional sentences, with five starters. Step 2 is Google or Microsoft in one tap, or email with an optional cell number. The description and number travel with the sign-up. When the workspace is created, Identity raises `WorkspaceSignedUp`. Setup keeps them in `setup_onboarding` (group-scoped RLS).
4. **Google confirms the address, so the workspace is made at once** and the Google account is connected. Google sign-in stays open for that workspace even before HQ switches it on for everyone. Microsoft lets organisations set addresses nobody verified, so a Microsoft sign-up (or any unverified address) gets the usual confirmation email first. An address that already has an account gets the "you already have a workspace" email, and the page says "check your email" either way. The OAuth state is `app~token`. The shared relay sends it to the shared host's sign-up callback (`app` is a reserved slug).
5. **The hub to check:** Home shows "Your hub is ready to check" with the owner's own words. `/setup?from=sign-up` fills in the description and suggests at once. Nothing changes until they apply it (ADR-0011).
6. **One tip a day, about what isn't done yet:** a daily command (09:40) visits workspaces with a tip due, in their own context. The tips are, in order:
   - "your hub is ready to check" on day 1, until setup is done;
   - "N days left" in the trial's last three days;
   - the next first step on days 2, 4 and 7, then every third day;
   - one "your trial has ended, your work is safe" note.
     Each tip goes once. Every email has a stop link. Tips stop when all first steps are done, when the owner stops them, or after the trial. The cell number is cleared when they stop.
7. **The trial is visible:** `/me` and `GET /setup/getting-started` carry the trial (package, end date, days left). Owners see a slim bar: "12 days left in your free trial · Growth, everything included. No card needed. Choose a package". It turns amber in the last three days.

## Consequences

- Choosing and paying for a package is 29C. Until then, "Choose a package" opens Settings → Modules.
- Tips go by email now. The same tips go on WhatsApp from our own number in 30B, which is why sign-up asks for the cell number.
- Sign-up by cell number with a code waits for Meta's authentication template (30B). Sign-up stays web-only; the phone app signs in.
