# Sprint 57B: shorter menus, one Settings page, simple homes

Goal: every role sees only what it uses, and a school student landing on any page understands it.

## Done
- **Menu in five short groups:** Work (open), Day to day, Clients and sales, Money and stock, Team (folded until you're on one of their pages). An owner's menu went from 51 items to about 14 visible.
- **One Settings page** (`/settings`): every set-up page as a card with one plain line, in Your business, How work flows, Getting started and Your account, with a search. Set-up pages left the menu; the quick bar still finds them.
- **Staff menu** (roles `staff` and `guest`): Home, My work, Calendar, Chat, Timesheet, Expenses, Leave, My payslips, Settings — one plain list. Their Settings page shows only Your account.
- **Staff home:** today's and late jobs with Start / Open, Start timer and Claim an expense buttons, this week's numbers.
- **Owner home:** money first; the industry numbers fold under "More numbers" (remembered).
- Menu fold state uses a new key (`uwh.nav.folds.v2`) so everyone starts with the new layout.

## Checks
Web 451 tests (new: staff menu, current group opens, Settings cards and search), oxlint, Prettier, build, speed budget; screens checked locally as Muzi, Lerato and Thabo with no page errors.
