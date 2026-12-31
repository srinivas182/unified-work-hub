# Sprint 57A: HQ that anyone can use

Goal: a person landing on any HQ page understands it and can use it without help.

## Done
- **Dashboard first.** HQ opens on a Dashboard: greeting, four numbers and a to-do list with a button on each item (email and card payments not set up, no package on sale, trials ending, seats over, ideas waiting, launch checks, passkey). `/overview` redirects to `/dashboard`.
- **Shorter menu.** Only the group of the current page is open (Customers on the Dashboard); a "Search the menu" box finds any page. Website and its bot are one item with tabs; the five security pages are one "Security" item with tabs. "My sign-in" moved beside the name.
- **Integrations made simple.** The Connected / Needs attention / Not set up numbers and the category chips filter the list; a search box; one row per service with Set up or Change, opening a side panel with the steps. A "Needed before testing" banner, and a note that payment gateways (Stripe, Yoco, PayFast) are set by each company in its own Settings.
- **Email is Brevo only on the page:** Brevo key, "Emails come from", "Name people see". The SMTP fields are hidden (`hidden: true`) and stay a server-file fallback.
- **AI model picker:** Claude Sonnet 5.5 (recommended), Opus 5.5, Haiku 5.5; the card says everything the one key powers. AI stays off until launch.
- **Plain words:** modules without design-record numbers or version codes, as cards with search; launch list starts on "Still to decide" with "Decided" and "Always in" behind filters; audit log as sentences ("HQ Owner: Signed in"); "Cells" shown as "Servers"; launch pages renamed Launch checks, What's in at launch, Open the doors.

## Checks
Web 448 tests, API HQ 119 + insights 47, PHPStan 0, Pint, oxlint, Prettier, speed budget.
