# ADR-0117: Equipment on the phone, labels and the SARS logbook

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 41C

## Context

ADR-0115 and ADR-0116 gave the company a register, planned maintenance, vehicle papers and a trip logbook, all on the web. But trips, readings and faults happen in the field. People need to find an asset by looking at it, not by searching a list. And a logbook is only useful at tax time if it comes out in the form SARS asks for.

## Decision

1. **Equipment on the phone** (`app/equipment`), in More, shown when the Assets module is on.
   - **What you have:** the assets you hold (`GET /assets/mine`), with vehicles first and what's coming up in plain words.
   - **Scan or type:** scan a label, or type a tag (A-0012) or a registration. `GET /assets/lookup` finds it among the companies the person can see, and otherwise says nothing matches.
   - **The asset screen:** the odometer, what's coming up (papers and plans), "Log a trip", "Reading" and "Report a fault" (which makes a repair job).
2. **Trips work with no signal.**
   - **Saving:** a trip waits in the phone's outbox (kind `trip`) with its own `client_ref`, so a resend makes one trip.
   - **Odometer:** the next trip starts where the last trip still waiting on the phone ended.
   - **Readings and faults:** these need signal. They are short, and a fault makes a job that someone has to act on.
3. **Labels** (`GET /assets/labels`): an A4 PDF, 3 across and 8 down, the size of common 63.5 × 33.9 mm sheets.
   - **On each label:** a QR code, the tag, the name, the registration and the company.
   - **The QR:** holds the asset's link on the workspace's own address. Any phone camera opens it in the browser, and the app's scanner reads the id from it.
   - **Choice:** print one asset's label or all of them. Nothing private is printed.
4. **The SARS logbook** (`GET /assets/{asset}/logbook?tax_year=2027&format=pdf|csv|json`) for one tax year (1 March to the end of February).
   - **Columns:** as in the SARS eLogbook: opening and closing kilometres for the year, then for each business trip the date, opening and closing kilometres, from, to and why.
   - **Private trips:** show kilometres only, because SARS needs no details.
   - **Kilometres not logged:** gaps between trips count as private and are shown separately, so the business share isn't overstated.
   - **Formats:** a PDF to hand in and a CSV for the accountant. Cells that could run as spreadsheet formulas are neutralised.
   - **Who can download:** the driver who has the vehicle, and people who manage or maintain equipment. Each download is audited.
5. **A rate limit of its own:** the PDFs count against `asset-files` (20 a minute per person), not against the shared limit for the rest of the person's API calls, so normal use never blocks a download.

## Consequences

- **In the field:** a driver can do everything in the field from the phone, even with no signal, and an admin can label every asset in a few minutes.
- **At tax time:** the logbook is ready to hand in, and the business share is honest.
- **Later:** taking trips from a tracker (GPS) can be added under Integrations. It would write the same trips, so the logbook won't change.
