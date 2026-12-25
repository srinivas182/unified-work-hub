# ADR-0119: Job cards, photos and the client's signature

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 42B

## Context

A technician on site needs to record what was done in the form the business needs (an aircon service differs from a network install), take photos, and get the client to sign. The client should get a tidy service report. Leaders sell this as add-ons or on higher plans (ServiceM8's Forms add-on, Jobber's checklists on select plans). Workflows, forms and industry packs are data (ADR-0008).

## Decision

1. **Job cards are data** (`field_card_templates`):
   - a name and the job type it's for (or any job);
   - up to 30 questions, each a short answer, long answer, number, yes or no, pick one, checklist or photos, with "must answer";
   - whether the client signs: always, if they can, or not at all.
     Keys come from the labels. Until a company makes its own card, a built-in "Service report" is used: what was done, tested and working, photos, anything to come back for. The card used is the one for the job's type, else the company's general one, else the built-in.
2. **A visit's filled-in card** (`field_visit_reports`, one per visit) is checked against the card on the server.
   - **Answers:** required answers must be there, numbers must be numbers, choices must be one of the options, and a required checklist must be fully ticked.
   - **The card is copied:** the questions are stored with the answers, so later changes to the card don't change old reports.
   - **Photos:** JPG, PNG or HEIC, up to 10 MB and 20 per card, each linked to its question. They are stored like other attachments and opened through short-lived signed links.
   - **The signature:** stored as path data (digits and M/L only), as with deliveries, together with the name the client types.
   - **Sending again:** the phone's own id makes a resend count once. While the visit is open, the card can be sent again to replace it.
3. **The service report:** a branded A4 PDF.
   - **Contents:** where, who, arrived and finished times, the answers, the photos and the client's sign-off.
   - **Opening it:** the team opens it from the visit. The client gets a private signed link, good for 30 days, that needs no account.
   - **Rendering:** the PDF engine fetches nothing from outside.
4. **The phone** (My visits, in More):
   - **The day:** in order, with the next visit highlighted, and Navigate and Call on each.
   - **One big button for the next step:** On my way, I'm here, fill in the job card, Finish the visit. "Couldn't do it" asks why.
   - **The card:** each question in a control made for it; the camera for photos (long-press to remove one); and the client's signature with their name.
   - **Before sending:** it says what's still needed in plain words, such as "Still needed: a photo for "Before and after"", before anything is sent.
5. **No signal:** steps and the card already wait on the phone when there's no signal, with the time they happened. A visit's steps wait behind anything already waiting for it, so the card always arrives before "done". 42C finishes offline working: opening the day with no signal, and sync.

## Consequences

- **Cards cost nothing extra:** a company describes its own card in a few minutes, with no add-on, and a report goes to the client the moment the work is done.
- **POPIA:** the client's signature and name are kept with the report, which belongs to the company's job record. Photos show the work, and technicians are asked not to photograph people.
