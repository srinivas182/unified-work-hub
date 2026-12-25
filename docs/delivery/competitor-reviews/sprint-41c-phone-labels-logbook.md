# Competitor review: Sprint 41C, the phone, labels and the SARS logbook

Researched on 25 December 2026, from the leaders' own help pages and sites.

## MaintainX

- **What they do:**
  - generate QR codes for assets and export them as a PDF to print on label sheets;
  - the mobile app scans a code to show the asset, open work orders or log a meter reading;
  - existing barcodes can be attached by scanning.
- **Their gap:**
  - only administrators can export codes by default;
  - users in their community describe pasting codes into label software to print them;
  - no trip logbook.

## Sortly

- **What they do:** QR and barcode labels for items, printed one at a time or in bulk, straight from Sortly. Unlinked labels can be printed first and then linked by scanning.
- **Their gap:**
  - inventory-first, with no maintenance or trips;
  - QR codes are mostly for finding items, not for logging work against them.

## Cartrack (SA)

- **What they do:** a SARS-ready logbook from the tracker, as PDF or Excel. Trips are marked business or private.
- **Their gap:**
  - every vehicle needs hardware and a subscription;
  - kilometres the tracker missed aren't shown.

## What we built and why

- **Labels:** one click prints them on standard 3 × 8 sheets, for one asset or all of them. Anyone who can see equipment can print, not only admins.
- **The QR:** opens the asset in any phone camera, or in our app's scanner.
- **On the phone:**
  - what you have, vehicles first;
  - scan or type a tag or registration;
  - log a trip with no signal, and the odometer carries on from the last trip;
  - readings, and faults that make a repair job.
- **The SARS logbook:**
  - follows the eLogbook columns, for the tax year, as a PDF and a spreadsheet;
  - private trips show no places;
  - kilometres nobody logged count as private and are shown, so the business share holds up if SARS asks.

## Gaps we closed in this sprint

- **Shared rate limit:** PDF downloads were counted against the same limit as all the person's other API calls, so a busy session could block them. They now have a limit of their own (found while testing).
- **Crowded header:** on the vehicle page, the title and seven actions crowded the header, so the registration broke across lines. The actions now wrap together under the title.

## Planned, not a gap of this sprint

- **GPS trips:** taking trips from a tracker, under Integrations.
