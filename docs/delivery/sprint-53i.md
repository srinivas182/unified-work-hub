# Sprint 53I: Deleting cancelled workspaces after 90 days

- **Goal:** Close the last POPIA gap before launch: delete a group's data 90 days after it cancels, with a switch in HQ that's on by default.
- **Status:** Done.
  - Decision: [ADR-0149](../adr/0149-deleting-cancelled-workspaces.md).
  - The POPIA finding is closed in [popia.md](../security/popia.md#sprint-31d-popia-review).

## Leader review

| Leader            | What they do                                                                                                                       | Their gap                                                                                          | What we built                                                                           |
| ----------------- | ---------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------- |
| Jobber            | Access ends after the paid period. Closing the account removes the information they're not obliged to keep. Reports export as CSV. | No date shown and no reminder before data goes. Deletion waits for the owner to close the account. | A date shown in HQ, two emails before it, and deletion by itself on day 90              |
| QuickBooks Online | Data can be exported for up to a year after cancelling, then it's deleted                                                          | Users say a year is short and there's little way to keep everything                                | 90 days, two reminders, and choosing a package before the date stops it                 |
| Xero              | Cancelled organisations are archived; the subscriber can reactivate them                                                           | Data is kept for years with no automatic end, which isn't what POPIA asks of an operator           | Deleted after 90 days by default; one HQ switch for a legal hold; invoices kept for tax |

## Built

- **The switch:** HQ → Cancelled workspaces, for HQ owners and admins.
  - "Delete cancelled workspaces after 90 days", on by default.
  - Off: nothing is emailed or deleted, and the page explains the POPIA risk.
- **The page:** waiting, emailed, deleting tonight and deleted counts, then each workspace with its day of 90, the emails sent and its date.
- **The emails:** the first goes on day 60, a last reminder 7 days before, and deletion on day 90. Choosing a package stops it. Switching back on after time off always gives an email and 30 days.
- **The deletion:**
  - **The cell:** every row, people who belong nowhere else, and every file. It refuses unless the workspace is cancelled.
  - **The control plane:** addresses, routes, custom domains and finder entries.
  - **HQ:** payment tokens. Invoices stay for 5 years (tax law).
- **The ended email:** when a paid package ends with no free package to land on, the email now says the work stays for now and that we'll email before anything is deleted. It used to say "You're now on the free package".

## Verified

- **The schedule:**
  - Emails go on day 60 and 7 days before.
  - Deletion happens on day 90, through the cell, and only for the cancelled workspace.
  - Addresses and finder entries go; the billing name stays; card tokens go.
  - It never runs twice.
- **The switch:**
  - It's on by default.
  - Off: nothing is emailed, deleted or called on the cell.
  - Back on: an email first and the date 30 days later.
- **Coming back:**
  - Coming back before the date clears it.
  - Cancelling again counts from that day.
  - A deleted workspace can't get a package.
- **Who can change it:** HQ support and finance can't see or change the switch.
- **If the cell refuses:** nothing changes, and it tries again the next night.
- **The cell:**
  - It deletes the cancelled workspace's rows, people and files on every disk.
  - Another workspace's rows and files are untouched.
  - It refuses a workspace that isn't cancelled, an unsigned call, and a confirmation for another group.
- **The HQ page:** it shows the switch, the dates and the states. Turning it off shows the POPIA warning.

| Check                                 | Result              |
| ------------------------------------- | ------------------- |
| API tests                             | 1142 of 1142 passed |
| PHPStan level 8                       | 0 errors            |
| Turbo build, typecheck, lint and test | 28 of 28            |
| Formatting                            | Passed              |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**
