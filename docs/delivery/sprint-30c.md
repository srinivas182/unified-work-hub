# Sprint 30C: Idea board, duplicates caught, voters told, what's new

- **Goal:** Customers help shape the product: one place for each idea, votes that add up, and everyone hears when it ships.
- **Status:** Done. Decision: [ADR-0079](../adr/0079-idea-board-duplicates-and-whats-new.md). Previews: [previews/sprint-30c](previews/sprint-30c/).

## Leader review

| Leader      | What they do                                                                       | Their gap                                                                            | What we built                                                                                        |
| ----------- | ---------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------- |
| Canny       | Admins merge duplicate posts; comments and votes move to the post that stays.      | Duplicates are cleaned up after the fact; big boards need constant merging by hand.  | Ideas like yours show while you type, with status and votes; "That's mine" votes instead of posting. |
| Featurebase | Shows related posts while posting (AI); changelog emails go to all known users.    | Matching sends post text to an AI service; the changelog is a broadcast to everyone. | Word-based matching on our servers (POPIA); the people who asked or voted get told when _it_ moves.  |
| Sleekplan   | Merging adds voters to the kept post; they get its later updates, no merge notice. | Works inside one board; a vendor serving many customers merges by hand.              | HQ flags the same idea from different workspaces; one answer reaches all of them, and their voters.  |
| Pendo       | Setting a request to Released adds it to a release log and can notify users.       | The release log is a separate page people have to visit.                             | A gift icon in the app with a dot until you've looked; notes are written once in HQ.                 |

Sources: Canny and Sleekplan help on merging posts; Featurebase changelog (similar-post suggestions) and help (changelog emails); Pendo help (communicate releases).

## Built

- **While typing an idea or issue:** up to five like it, with their status and votes; "That's mine" adds your vote. Other people's issues never show.
- **The server asks before a copy:** if it looks the same, it answers with the matches; "Mine is different, send it" goes through.
- **Voters told:** when a group admin or HQ moves an idea, its author and every voter get an email and push: planned, being built, live or not for now, with the reply. Once per change.
- **HQ merges across workspaces:** "Looks the same as" on matching items from different workspaces; one tap merges. The kept item shows how many workspaces asked and the votes in all. One answer goes back to every one of them.
- **What's new:** HQ writes short notes; every workspace sees them behind a gift icon, with a dot and "New" labels until opened.

## Verified

- **API:** similar matches by words and plurals, not unrelated titles; 409 with matches, then created with `different`; issues stay private; voters and author told once per change, the board's admin not told; HQ merge joins answers across two workspaces and refuses self-merge; changelog reaches cells in the feed; finance staff can't publish or merge; no workspace sees another's ideas.
- **Web:** typing shows matches, "That's mine" votes without posting, "Mine is different" sends `different`; What's new counts only notes since you last looked.

## Rating

**Ease of use 10/10 · against the leaders 10/10.** Nobody has to search before asking: the board does it while you type, and voting is one tap. People hear when their idea moves without following anything. HQ sees one idea from many customers, not ten copies.

## Still to come

- Word matching misses rewordings with no shared words; an AI match can come later behind the same endpoint, with no personal data.
- Rewards for accepted ideas and confirmed bugs: 30D.
