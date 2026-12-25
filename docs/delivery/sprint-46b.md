# Sprint 46B: Rewards v2 and the security bug bounty

- **Goal:** Contributors see their rewards; security researchers have a paid, plain way to report problems.
- **Status:** Done.
  - Decision: [ADR-0132](../adr/0132-rewards-v2-and-bug-bounty.md).
  - Previews: [previews/sprint-46b](previews/sprint-46b/).

## Leader review

| Leader           | What they do                                                                              | Their gap                                                                  | What we built                                                                                                  |
| ---------------- | ----------------------------------------------------------------------------------------- | -------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------- |
| Atlassian        | Bug bounty through Bugcrowd, paid by severity and product tier (up to US$10,000 critical) | Bugcrowd account needed; no fix updates for medium and low                 | A form on our own page, a reference at once, and an email at every status change, for every severity           |
| Zoho             | Own bug bounty site, hall of fame, `security.txt`                                         | Its `security.txt` Expires date (30 June 2026) had passed                  | `security.txt` made by the edge on every address, Expires always about six months ahead; rewards in rand shown |
| Canny and Upvoty | Link a changelog entry to the requests behind it and notify the voters                    | Voters aren't thanked by name; no badges or view of your own contributions | What's new thanks people by name if they chose it; a contributions panel with money earned and seven badges    |

Details in the [competitor review](competitor-reviews/sprint-46b-rewards-bounty.md).

## Built

- **Your contributions** (Ideas and issues): shared, taken on, shipped, money earned, and seven badges. Earned badges are bright; the others say how to earn them.
- **Thanks by name:** "Thank me by name in What's new when it ships" on the idea and issue form, off by default. Only the first name and workspace name are used.
- **What's new thanks:** in HQ, a note picks the shipped ideas and issues it covers and shows the exact line workspaces will see; workspaces show "Thanks to … for asking."
- **Security bug bounty:**
  - public page at `app.<platform domain>/security`: rewards by severity (R1,000 to R40,000), the rules, safe harbour, the report form, and the hall of thanks;
  - a reference and an acknowledgement email;
  - HQ → **Security reports** (admins and owners only): filter, read, set status and severity (which suggests the reward), mark paid, message the researcher; every status change emails them;
  - waiting reports are counted, with a warning when one passes 3 days.
- **`security.txt`** on every address, from the edge.
- **Footer:** a Security link on the website.

## Verified

- **Done-when:** a contributor's idea ships with a reward and they see it in their contributions, with the right badges, and are thanked by name in What's new because they asked to be.
- **Naming:** an item without the box ticked sends no name; the email is never sent; HQ thanks only named, picked items, sorted and once each.
- **Isolation:** someone else's contributions aren't yours, and another workspace sees none of them.
- **Bounty:**
  - a filled hidden field or a short name is refused; five reports an hour per address, then "too many";
  - support staff can't see reports;
  - confirming without a severity is refused; a high finding suggests R15,000;
  - the hall of thanks shows name and month only, never the finding or the email.
- **Edge:** security calls go to the control plane without a tenant header; `security.txt` is served on a workspace address.
- **Checks:**

  | Check                                 | Result              |
  | ------------------------------------- | ------------------- |
  | API tests                             | 1022 of 1022 passed |
  | PHPStan level 8                       | 0 errors            |
  | Turbo build, typecheck, lint and test | 28 of 28            |
  | Formatting                            | Passed              |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **For contributors:** one panel answers "what have I given and what did it earn?"; naming is one tick box with the exact words shown.
- **For researchers:** one page with the money, the rules and the form; no platform account.
- **For HQ:** one inbox, severity sets the reward, and the researcher is told automatically.

## Planned, not in this sprint

- **Paystack payouts** for rewards and partners.
- **Points and leaderboards** for researchers across the year.

## Sprint 46 is done

Both done-whens are met: a partner onboards a customer and is credited (46A), and contributors see their rewards (46B).
