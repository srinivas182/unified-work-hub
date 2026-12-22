# Walkthrough scripts (Sprint 19)

Step-by-step scenarios for Muzi and his teams on staging. Each one goes from enquiry to job, approval and close, using the real screens. We rehearsed every script through the API first (`apps/api/tests/Feature/Acceptance/RehearsalTest.php`), so these steps are known to work. In the walkthrough we're looking for confusion, missing steps and wrong words, not just bugs.

## Before the session

1. Run `php artisan uwh:acceptance-workspace --owner-email=<Muzi's email>` on staging (see the [README](README.md)). Write down the web address, the group inbox address and the shared password it prints.
2. Have one laptop for each person playing a role, plus one Android and one iPhone with the staging app (EAS preview build).
3. Open the observer sheet (below) and agree who takes notes.
4. Remind everyone: this is staging. The people are sample names on `.invalid` addresses and no email or WhatsApp reaches anyone.

| Person (sample)                 | Role                    | Plays                       |
| ------------------------------- | ----------------------- | --------------------------- |
| Muzi                            | Group owner             | Himself                     |
| Lerato Nkosi                    | Company owner, Ekasi    | Ekasi's owner or manager    |
| Sipho Dube                      | Supervisor, Ekasi       | Ekasi's service desk lead   |
| Thabo Khumalo, Nomsa Mahlangu   | Technicians, Ekasi      | Field staff (on the phones) |
| Zanele Mokoena                  | Finance, Ekasi          | Whoever approves purchases  |
| Ayanda Zulu                     | Company owner, Julocode | Julocode's owner or manager |
| Kagiso Molefe                   | Job lead, Julocode      | Julocode's project lead     |
| Lindiwe Sithole, Bongani Ndlovu | Developers, Julocode    | Julocode's team             |

## Script A: Ekasi, enquiry to close (about 30 minutes)

| #   | Who           | Do                                                                                                                               | Expect                                                                                                        |
| --- | ------------- | -------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------- |
| A1  | Facilitator   | Send an email to the group inbox from "Soweto Primary" (office@sowetoprimary…): "Wi-Fi down in the hall".                        | It's recognised as a known client and lands in **Ekasi's** inbox, with a ticket given to the next technician. |
| A2  | Sipho         | Open **Jobs**, find the ticket, set the priority to **Urgent**.                                                                  | The time target appears on the ticket (respond in 30 minutes, fix in 4 hours).                                |
| A3  | Lerato        | Open **Workflows**, open "Big quotes need approval", press **Try it**, then **Switch on**.                                       | The test run shows each step; switching on asks for a short note.                                             |
| A4  | Lerato        | Create a **Project** "New access points for the hall", quote amount R185 000, site Soweto Primary. Set the status to **Quoted**. | The workflow asks for approval. Lerato does **not** see it in her approvals: she asked, so Muzi stands in.    |
| A5  | Muzi (phone)  | Open **Approvals** on the phone and approve.                                                                                     | One answer settles both steps (company owner and group owner). The job shows "Approved" and the client step.  |
| A6  | Thabo (phone) | Open the ticket from **My work**, add a note and a photo, set it to **Done**. Try it once with the phone in flight mode.         | Offline: the change waits and is sent when back online, with a message saying so.                             |
| A7  | Muzi          | Open the **group dashboard**.                                                                                                    | The ticket is closed; the approval and response times are counted.                                            |

Questions to ask: Was it clear who had the ticket? Would Ekasi's real approval limits be the same? Is "Quoted" the right word for Ekasi?

## Script B: Julocode, a request and a work order (about 20 minutes)

| #   | Who         | Do                                                                                                   | Expect                                                                                        |
| --- | ----------- | ---------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------- |
| B1  | Facilitator | Email the group inbox from "Vilakazi Logistics": "Driver app".                                       | Known client of Julocode: a job in Julocode for the next developer, Kagiso can see it.        |
| B2  | Kagiso      | Open the job, press **Send a work order**, choose Ekasi: "Host the driver app", "Small VM, backups". | Ekasi's supervisor is told; the work order shows "Work order from Julocode (JUL-…)".          |
| B3  | Sipho       | Open the work order in Ekasi and set it to **Done**.                                                 | Julocode is told.                                                                             |
| B4  | Kagiso      | Open the app job and look at **Other companies**.                                                    | The work order shows as done, from Ekasi. Kagiso can see its status but not open Ekasi's job. |

Questions to ask: Do Julocode and Ekasi charge each other for this today? (That shapes inter-company invoicing in Sprint 22 and accounting in Sprint 25.)

## Script C: the group inbox and triage (about 15 minutes)

| #   | Who         | Do                                                                                             | Expect                                                                               |
| --- | ----------- | ---------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------ |
| C1  | Facilitator | Email the group inbox: "App and Wi-Fi for the new campus".                                     | Split: one job in Julocode, one in Ekasi, linked to each other. The reason says why. |
| C2  | Facilitator | Email from a new address: "Can you help? Please call me about a project."                      | Nothing matches: it waits in **Requests to sort** with a time limit. Muzi is told.   |
| C3  | Muzi        | Open **Requests to sort**, send it to Julocode and tick **Remember (their name) as a client**. | A job in Julocode; next time this person writes, they go straight to Julocode.       |

## Script D: field staff on the phone (about 15 minutes, Thabo and Nomsa)

| #   | Do                                                                                   | Expect                                                                      |
| --- | ------------------------------------------------------------------------------------ | --------------------------------------------------------------------------- |
| D1  | Sign in with the workspace address and the shared password; set up two-step sign-in. | Branded with Ekasi's colours and logo.                                      |
| D2  | Open **My work** and **My schedule**.                                                | Today's jobs and site visits.                                               |
| D3  | Open a job, change the status, add a note. Repeat in flight mode.                    | Works offline; sent later with a message.                                   |
| D4  | Reply to a customer from **Inbox**.                                                  | The reply goes out from Ekasi's mailbox (on staging: shown, not delivered). |
| D5  | Open **Ideas and issues**: report one thing that was hard, vote for one idea.        | The issue is private to you and the admins; the idea shows on the board.    |
| D6  | Under **Light or dark**, choose **Dark**, then open the web app on a laptop.         | The phone turns dark straight away; the web app follows the same choice.    |

## Capturing feedback

- Everyone uses **Suggest an idea** or **Report an issue** (in the guide on the web, **Ideas and issues** on the phone) during the session, so feedback lands on the idea board with the page it came from.
- The note taker adds anything said out loud, using the observer sheet.
- Muzi (group admin) marks each item **Planned**, **Not planned** or **Done** with a reply after the session. Items reach HQ without names.

### Observer sheet

| Script/step | What happened | Who was stuck, and for how long | Words that confused | Fast fix? (yes/no) | Idea board link |
| ----------- | ------------- | ------------------------------- | ------------------- | ------------------ | --------------- |
|             |               |                                 |                     |                    |                 |

**Fast fix** means safe to fix during Sprint 19 (wording, a missing link, a default). Anything bigger goes to [learnings](learnings.md) in Sprint 20 to decide.

## Fast fixes made from the rehearsal

| Found                                                                                                                   | Fixed                                                                                                                                                                        |
| ----------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| A company owner who asks for a big quote can't approve it, so Muzi stood in for step 1, then was asked again at step 2. | Someone who approves a step and is also an approver at the next step answers once; their approval is recorded on both steps, marked "Approved at the step before."           |
| The **Requests to sort** list loaded the email and each job one by one (slow with many requests).                       | Loaded together: the query count stays the same however many requests there are (new published lookups `InboxRouting::briefs`, `Jobs::findMany`, with a test that holds it). |
| Field staff couldn't suggest ideas, report issues or choose dark mode on the phone.                                     | **Ideas and issues** screen on the phone, with votes and the light/dark choice saved to the account.                                                                         |
