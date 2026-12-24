# ADR-0079: Idea board: duplicates caught, voters told, what's new

- **Status:** Accepted
- **Date:** 2026-12-24
- **Sprint:** 30C

## Context

The ideas board (ADR-0033, Sprint 20E) lets people suggest, vote and see statuses, and HQ answers. Leaders (Canny, Featurebase, Sleekplan, Productboard) show where boards go wrong: the same request posted many times, so votes split; staff merging by hand; and people who asked never hearing that it shipped.

## Decision

1. **Duplicates are caught while typing.** `GET /feedback/similar` scores the title against the group's board by shared words (common words ignored, plurals folded). The form shows the top five with their status and votes, and "That's mine" adds a vote instead. No AI is used, so nothing is sent to a provider.
2. **The server asks before a second copy.** `POST /feedback` answers 409 `similar` with the matches unless `different: true` is sent ("Mine is different, send it"). Issues only match the person's own issues unless they manage the board, so nobody sees someone else's report.
3. **Everyone who asked or voted hears when it moves.** When the status changes (from the group admins or from HQ), the author and every voter get an email and push: planned, being built, live, or not for now, with HQ's reply. They get it once per change.
4. **HQ merges across workspaces.** HQ's inbox flags items that look the same from different workspaces. Merging one into another (`PUT hq/feedback/{item}/merge`) makes it follow the kept item. One answer then goes to every workspace, and each workspace tells its own voters. Totals add up the votes. Workspaces never see each other's items or names.
5. **What's new is published from HQ.** Notes are written in HQ → What's new and travel to every cell in the platform feed (`changelog`). In the app, a gift icon shows a dot until the person opens it. "Last seen" is kept in the browser only.

## Consequences

- The similarity is word-based; it misses rewordings with no shared words. An AI-based match can come later behind the same endpoint, using text with no personal data.
- Merging is reversible (`into: null`); it doesn't move votes between workspaces, it only joins their answers.
