# Sprint 42B: My visits on the phone, job cards, photos and signatures

- **Goal:** The technician records the work on site the way the business needs, and the client signs.
- **Status:** Done. Decision: [ADR-0119](../adr/0119-job-cards-photos-signatures.md). Previews: [previews/sprint-42b](previews/sprint-42b/).

## Leader review

| Leader    | What they do                                                                    | Their gap                                            | What we built                                                   |
| --------- | ------------------------------------------------------------------------------- | ---------------------------------------------------- | --------------------------------------------------------------- |
| ServiceM8 | Forms add-on: choices, photos, signature, typed answers; PDFs on site.          | Add-on; custom forms need a higher plan; paid store. | Job cards included, with a built-in card from day one.          |
| Jobber    | Checklists with checkboxes, dropdowns, images, signatures; shared with clients. | Select plans only; per user.                         | Seven answer types, a branded report and a private client link. |

Details in the [competitor review](competitor-reviews/sprint-42b-job-cards.md).

## Built

- **Job cards (Visits → Job cards):**
  - a card for any job and one per job type;
  - seven answer types (short answer, long answer, number, yes or no, pick one, checklist, photos), "must answer" and reordering;
  - whether the client signs: always, if they can, or not needed;
  - "Service report" built in until a company makes its own.
- **On the phone (More → My visits):**
  - today and tomorrow in order, with the next visit highlighted and Navigate and Call on each;
  - the visit screen with one big button for the next step: On my way, I'm here, fill in the job card, Finish the visit; and "Couldn't do it" with a reason;
  - the job card, with each question in its own control, the camera for photos and the client's signature with their name;
  - before sending, a plain list of what's still needed.
- **Offline:** steps and the card wait on the phone when there's no signal, in order, with when they happened.
- **The service report:**
  - on the visit: the answers, photos, signature and "Sent by";
  - a branded PDF;
  - "Link for the client", a private link good for 30 days.

## Verified

- **Making a card:** the built-in card shows until a company makes "Aircon service". Its question keys come from the labels. A second card for the same job type is refused, and so is a choice with one option. Sipho's visit now uses "Aircon service".
- **Checking the card:**
  - a card without "What was done" is refused with that question's name;
  - a card without a signature is refused with "Ask the client to sign and type their name";
  - a signature that isn't path data is refused;
  - a proper card with a photo is kept: "yes" becomes Yes and an empty answer stays empty;
  - sent twice from the phone, it's kept once.
- **The report:** the PDF opens. The client's private link opens it with no account, and a tampered link is refused.
- **Access:** another technician can't open or send the card, and staff can't change cards. Another workspace sees nothing.
- **Phone:** the missing list names each gap. A comma decimal becomes a point. Photos go with their question. With no signal, "arrived", the card and "done" wait in that order. A later step waits behind them even with signal, and they're sent in that order.
- **Checks:**

  | Check                                 | Result            |
  | ------------------------------------- | ----------------- |
  | API tests                             | 949 of 949 passed |
  | PHPStan level 8                       | 0 errors          |
  | Web tests (field)                     | 3 of 3 passed     |
  | Mobile tests                          | 73 of 73 passed   |
  | Turbo build, typecheck, lint and test | 28 of 28          |
  | Formatting                            | Passed            |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **On the phone:** the technician always sees one obvious next step, and the card never fails silently.
- **For the client:** they get a branded report the moment the work is done.
- **Not screenshotted:** the phone screens are covered by the mobile tests; the PNGs show the web pages and a real service report.

## Still to come in Sprint 42

- **42C:** opening my visits and job cards with no signal, sync when back online, and the done-when.
