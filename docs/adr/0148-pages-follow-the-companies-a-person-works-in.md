# ADR-0148: Pages follow the companies a person works in

- **Status:** Accepted
- **Date:** 2026-12-26
- **Sprint:** 53G (role-by-role walkthrough)
- **Builds on:**
  - ADR-0020: permissions
  - ADR-0065: modules
  - ADR-0146: numbers on every page

## Context

The 53G walkthrough signed in as 43 people on a real local workspace: Gatsheni Holdings, with an IT company, a software company and one company for each of the 15 industry packs. It visited every page in their menus, on desktop, at phone width, in the phone app and in HQ. Problems turned up that tests with one company could not show:

- **Menus showed other companies' modules.** The menu showed a module when it was on in any company in the group. An IT supervisor saw Bookings, Visits, Dispatch, Fleet and Properties because other companies in the group use them.
- **Pages picked a company the person isn't in.** Pages listed every company in the group (the workspace lists them all, so work can be sent between companies) and opened the first one. On the IT supervisor's Bookings page this showed "Your booking page is closed" for an ECD centre he doesn't work for.
- **Branding, words and first steps came from the wrong company.**
  - With no company chosen, the name, colours and words came from the founding company. A property manager saw "Ekasi iT Solutions" and "Tickets".
  - First steps on Home came from whichever company was listed first.
- **Numbers kept the default words.** The page said "Tickets" while its numbers said "Open jobs".
- **The phone app had the same problems.**
  - The technician's own list of jobs failed: `open=true` was refused, so the screen said "all caught up" beside "1 open job".
  - The Checks screen looked up Expenses, whatever module it asked for.

## Decision

1. **Companies the person works in.** This means every company for the owner and group-wide roles; otherwise the companies they're a member of (`memberCompanies` on the web, `memberCompanyIds` on the phone). Company pickers start from this list. The full list is kept only where work is sent between companies.
2. **A menu item shows when one company the person works in has the module on and gives them the permission** (`usableSomewhere`). The two used to be checked separately.
   - **Group-wide pages** (Go live, Copy set-up) are marked `groupWide` and show only to the owner and group roles, matching the API.
   - **The phone's More menu** checks permissions as well as modules.
3. **Signed in, the active company is one the person works in.** The menu, words and colours follow it. First steps follow the company picked on Home, else the active company, and name it when there are several.
4. **Numbers come in the company's own words.** The insights endpoint rewords our own labels and titles, never people's data, using the company's terms. Across several companies it uses only the words they all share. Home's job tiles do the same on the web.
5. **Home follows the role.**
   - Finance sees money at a glance and HR sees people at a glance (one row).
   - Industry numbers appear only when the person holds one of that module's permissions.
   - Someone who asks to buy sees their own requests rather than a refusal.
6. **Smaller rules found on the way:**
   - Query booleans accept `true`/`false` as well as `1`/`0`.
   - Signed-in people get 300 API calls a minute, counted per person for phone tokens and web sessions alike. Anyone not signed in stays at 120 a minute per network address.
   - HQ has a menu on phones and doesn't ask the control plane for a workspace.
   - Charts carry no text on coloured segments.
   - The default brand teal is the darker step, 5.4:1 against white text.

## Consequences

- People see only what they can use, where they work, in their own words. The API was already refusing the rest; now the screens don't offer it.
- The walkthrough scripts stay outside the product. The report lists how to repeat the walkthrough on staging.
- Not changed: an HR person's phone still asks for equipment numbers on the Equipment screen and gets a quiet refusal. Equipment is personal ("my equipment"), so it stays in the menu for everyone.
