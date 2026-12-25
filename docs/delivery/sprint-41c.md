# Sprint 41C: Equipment on the phone, labels and the SARS logbook

- **Goal:** Do it in the field, find it by looking at it, and hand the logbook to SARS.
- **Status:** Done. Decision: [ADR-0117](../adr/0117-assets-on-the-phone-labels-and-sars-logbook.md). Previews: [previews/sprint-41c](previews/sprint-41c/).

## Leader review

| Leader    | What they do                                                       | Their gap                                            | What we built                                                      |
| --------- | ------------------------------------------------------------------ | ---------------------------------------------------- | ------------------------------------------------------------------ |
| MaintainX | QR codes exported as a PDF; scan to see an asset or log a reading. | Admin-only export by default; no trip logbook.       | Labels in one click on standard sheets; scan or type on the phone. |
| Sortly    | QR and barcode labels, one at a time or in bulk.                   | Inventory only; scanning is mainly for finding.      | Scanning opens the asset to log a trip, a reading or a fault.      |
| Cartrack  | SARS-ready logbook from a tracker, PDF or Excel.                   | Hardware for each vehicle; missed kilometres hidden. | SARS logbook with no hardware; unlogged km shown as private.       |

Details in the [competitor review](competitor-reviews/sprint-41c-phone-labels-logbook.md).

## Built

- **The phone** (More → Equipment):
  - **What you have:** vehicles first, with what's coming up ("Licence disc runs out in 21 days").
  - **Find an asset:** scan a label, or type a tag or a registration.
  - **The asset screen:** the odometer, what's coming up, and big buttons for "Log a trip", "Reading" and "Report a fault".
  - **Log a trip:** work or private, from, to and why. The start odometer is filled in and the kilometres are worked out. With no signal, the trip is saved on the phone and sent later; the next trip starts where it ended.
- **Labels:**
  - "Print labels" on the Equipment page, and "Label" on each asset;
  - an A4 PDF, 3 × 8, with a QR code, tag, name, registration and company on each label.
- **The SARS logbook:** on each vehicle, a choice of tax year, then a PDF or a spreadsheet.
  - **For the year:** opening and closing odometer, business and private kilometres, and the business share.
  - **For each business trip:** the date, kilometres, where and why.
  - **Private trips:** kilometres only.
- **Polish:** on the vehicle page, the actions now wrap together under the title.

## Verified

- **The logbook:** Sipho logs four trips in the 2026/27 tax year: 410 km for work, 40 km private, 150 km not logged, then 200 km for work. One trip from February 2026 is in the year before.
  - **The year:** opening 40 000 km, closing 40 800 km, 610 km business, 190 km private (150 km of it not logged), 76% business. The February trip is left out.
  - **The spreadsheet:** has the business rows and no private places.
  - **The PDF:** opens as a PDF.
  - **Audit:** both downloads are audited.
  - **Access:** Thabo, who doesn't have the van, is refused.
- **Labels and lookup:** the labels PDF prints. A label's link, a typed "a-0001" and "ca 123-456" all open the right asset. "A-9999" says nothing matches.
- **What I have:** Sipho sees his Hilux, then his laptop, but not Thabo's drill.
- **Isolation:** another group gets "not found" for the logbook and lookups, is refused labels, and sees nothing of ours under "what I have".
- **Phone:** offline trips are kept and the odometer carries on; each trip is sent once with its own reference; a refused trip says where it went.
- **Checks:**

  | Check                                 | Result            |
  | ------------------------------------- | ----------------- |
  | API tests                             | 940 of 940 passed |
  | PHPStan level 8                       | 0 errors          |
  | Web tests (assets)                    | 4 of 4 passed     |
  | Mobile tests                          | 70 of 70 passed   |
  | Turbo build, typecheck, lint and test | 28 of 28          |
  | Formatting                            | Passed            |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **Labels:** one click, on standard sheets.
- **On the phone:** scan and log works with no signal.
- **The logbook:** ready to hand in, and it doesn't overstate business travel.
- **Not screenshotted:** the phone screens are covered by the mobile tests; the PNGs show the web pages and both PDFs.

## Sprint 41 wrap-up

- **Done when:** "A vehicle's service is due and the job is created automatically." Met.
  - **By reading (41A):** a reading inside the lead window makes the service job.
  - **By trip (41B):** a trip that takes the odometer within 500 km of the service makes the job, with nobody running anything.
- **Built across 41A to 41C:**
  - the equipment register with plans by date or meter;
  - vehicle papers with renewal jobs;
  - the trip logbook and the SARS export;
  - Delivery's vans brought over;
  - QR labels;
  - all of it on the phone, also with no signal.
- **Decisions:** ADR-0115, ADR-0116, ADR-0117.

## Next

- **Sprint 42:** field service: a dispatch board and routes, mobile forms with photos and signatures, and full offline with sync.
