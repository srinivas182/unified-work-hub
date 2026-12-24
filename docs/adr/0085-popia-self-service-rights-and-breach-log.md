# ADR-0085: POPIA rights people can use themselves, and a security-compromise log

- **Status:** Accepted
- **Date:** 2026-12-24
- **Sprint:** 31D

## Context

POPIA gives people the right to ask what a business holds about them (s23), to have it corrected or deleted (s24), and to be told when it has been reached by someone who shouldn't have (s22). We are the **operator** for our customers' data and the **responsible party** for our own customers' account and billing data (see [POPIA requirements](../security/popia.md)).

Leaders leave most of this to admins. HubSpot and Zoho CRM give admins a request list and a page where contacts can ask, but an admin still exports or deletes by hand. Slack sends members to their workspace's Primary Owner. Microsoft Priva automates searches but needs a privacy team and extra licences. Breach handling is a document in most products, not a tool.

The Information Regulator requires security compromises to be reported on its eServices portal, and Information Officers to be registered there.

## Decision

1. **Every module says what it holds about a person.** A module registers a `PersonalDataSource` (in `App\Support\Privacy`) with the `uwh.personal-data` tag. It has three parts:
   - `label()`;
   - `export(userId)`;
   - `erase(userId)`, which returns what the law makes it keep, in words the person reads.

   Identity collects the sources. Sources run inside the group's tenant context, so they can only see that group's rows. The first sources are Identity, Audit, Chat, Feedback, Staff and Leave. New modules with personal data add one; the arch rules stay intact because the contract lives in shared support.

2. **Download my data is self-service and immediate.** Preferences → Your data → Make my copy builds a JSON file from every source and stores it privately. A 10-minute signed link downloads it. Files are deleted after 7 days by `identity:purge-privacy-exports`, which runs from the file listing so it needs no tenant context.
3. **Deletion is asked for by the person and decided by the owners.**
   - The request emails the group's owners and admins and shows the answer-by date (30 days, PAIA's yardstick for "reasonable time"). Asking twice doesn't restart the clock.
   - People with `identity.privacy.manage` (group admins by default, and owners) approve or decline.
   - Declining needs a reason the person will read. The email tells them they can complain to the Regulator.
   - Approving does four things:
     - Every source erases, running _as the person_, so chats that only members can see are reached too.
     - The person's memberships here are removed one by one, so seat counts follow.
     - If no other workspace has the person, the sign-in account is blanked: name "Former member", an undeliverable `.invalid` address, no phone, a random password, and all passkeys, social sign-ins, tokens and devices gone.
     - The person gets one last email, at the address captured before blanking, listing what was kept and why. Examples: staff and leave records for three years (BCEA s31); the audit log for its retention period.
   - The only owner can't be deleted until there's another owner.
4. **Whether another workspace has the person** is answered by `identity_other_memberships(uuid)`, a `SECURITY DEFINER` function. It returns a count only, and only for someone in the caller's own workspace. `memberships` becomes NO FORCE for the owner role, following the `chat_rooms`/`audit_events` precedent. `uwh_app` stays bound by the policy, and the RLS catalogue test lists the exception.
5. **A security-compromise log in HQ.**
   - Steps: write it down; tell the affected customers' owners and admins at once (a signed call to each cell, which emails them with what happened, what may be affected and what to do); then the Regulator step; contain; close.
   - The Regulator step needs either the eServices reference, or a written reason we don't report it (usually because the customer, as responsible party, reports their own data).
   - Closing is refused until customers are told and the Regulator step is done.
   - Every step is audited. The runbook is [operations/security-compromise.md](../operations/security-compromise.md).
6. **Our Information Officer is a platform setting.** It is set in HQ (name, email, deputy, Regulator registration number, address), fed to every cell, and shown on the website's new `/privacy` page with the rights in plain words.

## Consequences

- Once the account is blanked, a deleted person's history still reads "Former member". If another workspace still has them, their name stays on old records in this workspace; the email says their account stays because another workspace uses it.
- The PAIA manual and record of processing are drafts, and the external POPIA review by a privacy lawyer is still to come before launch.
- Customers who need to delete _client_ records (not staff) use the existing remove actions; a client-facing request page is a later step (Sprint 44, compliance module).
