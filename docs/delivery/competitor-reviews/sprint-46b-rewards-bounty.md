# Competitor review: Sprint 46B, rewards v2 and the security bug bounty

Researched on 26 December 2026, from Atlassian's bug bounty reports, Zoho's bug bounty terms and security.txt, and Canny's and Upvoty's changelog pages.

## Atlassian (bug bounty)

- **What they do:**
  - pays by severity (CVSS) and product tier, through Bugcrowd: for core cloud products, up to US$10,000 for critical, US$3,600 high, US$1,200 medium, US$300 low;
  - publishes quarterly stats; about a third of submissions are valid;
  - gives fix updates for critical and high findings only.
- **Their gap:** researchers need a Bugcrowd account; no updates for medium and low.

## Zoho (bug bounty)

- **What they do:** its own bug bounty site with a hall of fame, rewards at its discretion by severity, and a `security.txt`.
- **Their gap:** the `security.txt` we read had an Expires date of 30 June 2026, so it had already expired.

## Canny and Upvoty (feedback and changelog)

- **What they do:** link a changelog entry to the requests behind it, and notify everyone who voted when it ships.
- **Their gap:** voters are told, but never thanked by name in the public note; there are no badges or a view of what you've contributed.

## What we built and why

- **Bounty without a platform account:** a plain form on our own site, a reference and an email at once, and an email at every status change, for every severity.
- **Rewards in rand, published:** R1,000 to R40,000 by severity, on the page.
- **`security.txt` that can't go stale:** made by the edge, Expires always about six months ahead.
- **Hall of thanks** by name and month only, for researchers who agreed.
- **Rewards v2:** a "your contributions" panel with counts, money earned and seven badges; and What's new thanks people by name, only if they ticked the box.
