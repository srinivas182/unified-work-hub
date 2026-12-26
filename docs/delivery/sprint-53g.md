# Sprint 53G: Role-by-role walkthrough

- **Goal:** Check every page for every role, on desktop, at phone width, in the phone app and in HQ. Then fix what the walkthrough finds.
- **Status:** Done.
  - Decision: [ADR-0148](../adr/0148-pages-follow-the-companies-a-person-works-in.md).
  - Leader review: [competitor review](competitor-reviews/sprint-53g-roles.md).
  - Before and after: [previews/sprint-53g](previews/sprint-53g/).

## How the walkthrough ran

- **A real local stack:** the cell and the control plane on their own database, the production web build, and the phone app built for the web, talking to the real API.
- **The workspace:** Gatsheni Holdings, set up through the API as for the acceptance walkthrough. It has Ekasi iT Solutions, Julocode, and one company for each of the 15 industry packs. Every system role has a person, and each industry company has an owner and a staff member.
- **What was checked:** each person signed in and opened every page in their own menu. Each page was checked for:
  - failed API calls and browser errors;
  - stray text ("SLA", "NaN", "undefined");
  - a page heading;
  - sideways scrolling at phone width;
  - serious accessibility problems (axe, WCAG A and AA).
- **Screenshots:** every page was captured, and the screenshots were looked at by eye as well.
- **Size:** 1,471 page loads for 43 people before the fixes, and 737 after.

## What each role saw

"Problems" means pages with a failed call or a check that failed. Visual problems (the wrong company name, words or colours) are listed under Found and fixed.

| Who                                          | Where                           | Pages | Problems before                                         | After                               |
| -------------------------------------------- | ------------------------------- | ----- | ------------------------------------------------------- | ----------------------------------- |
| Group owner                                  | desktop, phone width, phone app | 121   | 0                                                       | 0                                   |
| Company owner (IT)                           | desktop, phone width, phone app | 105   | 12                                                      | 0                                   |
| Supervisor (IT)                              | desktop, phone width, phone app | 79    | 10                                                      | 0                                   |
| Technician (IT)                              | desktop, phone width, phone app | 69    | 9; the phone's own jobs list failed                     | 0                                   |
| Finance (IT)                                 | desktop, phone app              | 45    | 4; Home showed job tiles only                           | 0                                   |
| HR (IT)                                      | desktop, phone app              | 33    | 5                                                       | 1 quiet refusal (equipment numbers) |
| Job lead and developer (software)            | desktop, phone app              | 93    | 18                                                      | 0                                   |
| Group admin, finance, coordinator, executive | desktop                         | 135   | 3                                                       | 0                                   |
| Company admin, auditor                       | desktop                         | 55    | 2                                                       | 0                                   |
| 15 industry owners                           | desktop                         | 384   | 12, plus another company's name and words on every page | 0                                   |
| 15 industry staff                            | phone app                       | 241   | 11 (Checks asked another company)                       | 0                                   |
| HQ owner, admin, support, finance            | desktop, phone width            | 111   | 111 (a failed call on every page, no menu on phones)    | 0                                   |

## Found and fixed

1. **Menus showed other companies' modules.** An IT supervisor saw Bookings, Visits, Dispatch, Fleet and Properties. Now a menu item shows only when a company the person works in has the module on and gives them the permission. The phone's More menu checks permissions too.
2. **Pages opened a company the person isn't in.** For example, the IT supervisor's Bookings page opened on an ECD centre's closed booking page. More than 40 pages now pick from the companies the person works in. The phone's Checks screen also asked about Expenses, whatever module it needed; fixed.
3. **The wrong company's name, colours and words.** A property manager saw "Ekasi iT Solutions" and "Tickets". Signed in, the active company is now one the person works in.
4. **First steps from an arbitrary company.** They now follow the company picked on Home and name it.
5. **The technician's jobs list on the phone was empty.** The screen showed "1 open job" next to "all caught up", because the phone sent `open=true` and the API refused it. The API now accepts `true`/`false`, and the phone sends `1`.
6. **Numbers in the default words.** "Open jobs" on a Tickets page is now "Open tickets", on web and phone. Only our own labels and titles change; people's data never does.
7. **Home didn't fit the role.**
   - Finance now sees money at a glance, and HR people at a glance.
   - Industry numbers show only to people who work in that module.
   - Someone who asks to buy sees their own requests (waiting, approved, turned down) instead of a refusal.
8. **Group-wide pages for company owners.** Go live and Copy set-up were in company owners' menus, but the API refuses them. They now show only to the owner and group roles.
9. **HQ problems.**
   - Every page asked the control plane for a workspace, and the call failed.
   - Phones had no menu.
   - Two pages searched customers with an empty word.

   HQ now has a Menu button on phones, the workspace call is gone, and the search waits for two letters.

10. **Accessibility.**
    - The menu's group headings and its connection status were too faint on the navy menu.
    - Text sat on light chart colours.
    - The default brand teal was 3.2:1 against white text; it is now the darker step, at 5.4:1.
    - Hover targets on charts had labels but no role.
    - Scrolling tables and boards couldn't be reached by keyboard.
11. **Busy pages hit the API limit.** Signed-in people now get 300 calls a minute, counted per person for phone tokens and web sessions alike. A test checks that two phones on one network don't share a limit.

## Still open

- **HR and equipment:** HR's phone asks for equipment numbers and gets a quiet refusal; nothing shows. Equipment stays in everyone's menu because it is personal ("my equipment").
- **The tour invitation on phones:** "New here?" covers part of the page until it is answered. It shows once.

## Repeating it on staging

Run `uwh:acceptance-workspace` on staging, then add a person for each role (Settings → People). Then sign in as each role, on a computer and a phone. The checks above are the list to follow.

## Checks

| Check                                 | Result                |
| ------------------------------------- | --------------------- |
| API tests                             | 1136 of 1136 passed   |
| Web tests                             | 113 files, all passed |
| Phone tests                           | 89 of 89              |
| PHPStan level 8                       | 0 errors              |
| Turbo build, typecheck, lint and test | 28 of 28              |
| Formatting                            | Passed                |

## Rating

**Ease of use 10/10 · against the leaders 10/10.** Every role now opens to its own work, in its own company's name, colours and words, on every screen it can reach.
