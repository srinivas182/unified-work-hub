# ADR-0062: Closing the Sprint 25 gaps (ticket threads, client photos, repeat questions, checklist "who")

- **Status:** Accepted
- **Date:** 2026-12-23
- **Sprint:** 26-0

## Context

From Sprint 26 every sub-sprint must reach 10/10 on ease of use and against the leaders, and gaps are fixed rather than listed. Four gaps kept 25B–25D at 9: client emails and WhatsApps after a ticket was made stayed in the Inbox; clients couldn't send photos; articles were drafted one ticket at a time; and every onboarding task went to the manager.

## Decision

1. **One thread per ticket.** Inbox raises `ReplySent` (ids only) when a person replies on a conversation linked to a job; Desk also listens to `MessageReceived`. Both copy the message onto the ticket once (`desk_messages.inbox_message_id`), through `Inbox\Contracts\ClientMessages::jobMessage`, with quoted email history removed. A client writing again opens a fixed or waiting ticket (the clock runs again). Replies sent from the ticket go out through the conversation and aren't copied twice.
2. **Client photos.** The help page and the private link take up to 5 photos (JPEG, PNG, WebP, HEIC; 8 MB each, checked by content). They're stored as files on the ticket's job (`Work\Contracts\Jobs::addClientFile`), shown as thumbnails in both threads through short-lived signed links (`fileLinks`, which for a client is limited to their own ticket's job). A reply can be just a photo.
3. **Questions that keep coming back.** Fixed tickets from the last 90 days without an article are grouped by the words in their titles; groups of two or more are offered as "Draft one article from these", which drafts one article from all of them (same redaction and human publishing as ADR-0060).
4. **A "who" on checklist tasks.** Each checklist task goes to the job's owner (default), "the person it's about", or a named person. A task for the person it's about stays with the owner, marked (`work_job_tasks.for_subject`), until that person has an account; Staff moves it to them when their invite is accepted (`Jobs::assignSubjectTasks`).

## Consequences

- Staff and clients see the whole conversation in one place, whichever way it happened.
- Repeat questions are found for the team instead of relying on someone noticing.
- Grouping is by title words, which misses tickets worded very differently; the team can still draft from any single ticket.
