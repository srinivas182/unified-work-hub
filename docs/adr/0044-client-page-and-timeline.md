# ADR-0044: One page per client, a shared timeline contract, and sharing per client

- **Status:** Accepted
- **Date:** 2026-12-22
- **Sprint:** 21B

## Context

Since Sprint 16 the group has kept one client list (ADR-0031), but each client was only a row in that list. What happened with a client was spread over the inbox, jobs and people's heads. Groups also asked to keep some clients to the companies that serve them.

## Decision

1. **A page per client** (`GET /clients/{id}`) shows:
   - the client;
   - the people at the client (`client_contacts`, one main contact);
   - one timeline, newest first.
2. **What's on the timeline:**
   - **From the Clients module:** notes, calls, visits and meetings people log (`client_activities`).
   - **Jobs:** jobs for the client, through `Jobs::forClient`.
   - **Other modules:** anything that implements `Clients\Contracts\ClientTimelineSource`, registered with a container tag. The inbox adds the client's emails and WhatsApps, matched by the addresses and numbers of the client and its contacts.
   - **Permissions:** each source returns only what the signed-in person may see.
   - **Coming in Sprint 22:** quotes and invoices join the same way.
3. **Jobs can belong to a client:**
   - The `work_jobs.client_id` column is nullable and only added, never changed (expand only).
   - It is set on create or update and must be one of the workspace's clients.
   - A job made from an email is linked to the client automatically, by the sender.
4. **Sharing per client:**
   - Clients stay shared with the whole group by default.
   - A client with `shared = false` is seen only by the companies that serve them and by group-wide roles.
   - This is enforced in the Clients service, on top of the group's row-level security.
   - Request routing still recognises every client.
5. **Last contact** is the newest email, WhatsApp, call, visit or meeting, shown as warm (up to 14 days), cooling (up to 45 days) or cold.

## Consequences

- The pipeline (21C), leads from the inbox (21D) and the phone (21E) build on this page.
- Duplicate clients still need merging; that comes later.
