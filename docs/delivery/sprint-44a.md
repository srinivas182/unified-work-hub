# Sprint 44A: Compliance checks, inspections and certificates

- **Goal:** Checks done on time and followed up, and certificates that never lapse.
- **Status:** Done. Decision: [ADR-0124](../adr/0124-compliance-checks-and-certificates.md). Previews: [previews/sprint-44a](previews/sprint-44a/).

## Leader review

| Leader        | What they do                                                          | Their gap                                           | What we built                                                                         |
| ------------- | --------------------------------------------------------------------- | --------------------------------------------------- | ------------------------------------------------------------------------------------- |
| SafetyCulture | Mobile inspections, corrective actions; free to 10 people, then paid. | A separate app; certificate expiry isn't its focus. | Failures become jobs where the work lives; certificates with renewal jobs; SA checks. |

Details in the [competitor review](competitor-reviews/sprint-44a-compliance.md).

## Built

- **The Compliance module,** off until an owner switches it on.
- **Checks** that repeat every day, week, month, 3 months or year.
  - **Starting points:** eleven ready-made checks to add in a tap.
  - **Each check has:** who does it (or anyone) and an owner.
  - **Items:** yes / no / n/a, a number with its range, or words, and a photo when needed.
- **Due now:** each check shows on its day with "Do it", or as late with the last day to do it.
- **Doing a check:**
  - big buttons and numbers, with "Should be 0 to 5 °C";
  - anything failing asks "What's wrong?" and says a job goes to the owner;
  - each failed item becomes a job "Fix: …", and numbers out of range are high priority.
- **Missed checks:** recorded by themselves every morning, with the owner told.
- **Certificates:** COC, licences, tax status, COIDA, B-BBEE and more.
  - **Before expiry:** a renewal job 1, 2 or 3 months before, and reminders 2 weeks before and on the day.
  - **Renewed:** puts in the new dates and closes the job.
  - **The copy** is kept with the certificate.
- **The record:** every check with who did it, the answers, photos and the fix jobs.
- **Tiles:** on time (30 days), due now, fixes open, certificates to renew.
- **Phone:** Checks under More. They open with no signal. A check done offline waits with its photos and goes once with signal.

## Verified

- **Fridge check with a failure:**
  - Naledi does the fridge check: 8.5 °C (should be 0 to 5), with a note and photo.
  - A high-priority job "Fix: Fridge temperature (Fridge and freezer temperatures, Kitchen)" goes to the owner, who is told.
  - Sending again from the phone gives the same record, and it's no longer due today.
- **Missed by itself:** with nobody doing the daily "Opening" check, the 06:20 run on 4 February records 1, 2 and 3 February as missed and tells the owner. On-time drops to 0%. The monthly fire check stays open until 28 February, shown as late.
- **Certificates:** an electrical COC expiring 31 March gets a renewal job straight away (58 days left), with a reminder on 17 March. Renewing closes the job, and the copy opens through its signed link.
- **Access:** staff do checks but can't set them up or see the record. A check already done for its period, or not yet due, is refused. Another workspace can't see or do the check.
- **Phone:** a check done with no signal waits; back online, the photo goes first and then the check, once.
- **Checks:**

  | Check                                 | Result            |
  | ------------------------------------- | ----------------- |
  | API tests                             | 971 of 971 passed |
  | PHPStan level 8                       | 0 errors          |
  | Web tests (compliance)                | 2 of 2 passed     |
  | Mobile tests                          | 77 of 77 passed   |
  | Turbo build, typecheck, lint and test | 28 of 28          |
  | Formatting                            | Passed            |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **For staff:** today's checks with one tap per item, on the phone even with no signal.
- **For owners:** failures become jobs, missed checks are recorded, and certificates never lapse.

## Still to come in Sprint 44

- **44B:** POPIA records: the Information Officer, the register of processing, requests from people, and security compromises.
- **44C:** starter templates for retail, hospitality, healthcare practices, education and manufacturing.
