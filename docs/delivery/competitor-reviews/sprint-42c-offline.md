# Competitor review: Sprint 42C, finishing a job with no signal

This review uses the leader research from 42A and 42B, plus our own field rules.

## What leaders do

- **Jobber and ServiceM8:** technicians work from a phone app with job cards, photos and signatures (42A and 42B reviews). Both apps show the day's schedule and job details on the phone.
- **The gaps that matter in South Africa:**
  - signal is patchy on many sites;
  - a dispatcher can move work while a technician is out of reach;
  - office staff need to know when things really happened, not when the phone found signal.

## What we built and why

- **The day and its job cards open from the phone** with no signal, with a banner saying how old the copy is.
- **Steps, the job card, photos and the signature wait in order** with the times they happened, so a late sync doesn't change the record.
- **Sync is automatic** when the app comes back to the front and every 30 seconds while something waits. "Send now" is there too. Anything refused comes back with the server's reason.
- **A started visit can't be moved to someone else,** so a technician working with no signal never loses their work.

## Gaps we closed in this sprint

- **Opening the day:** before this sprint, My visits and the job card needed signal to open, even though changes could be kept offline.
- **Waiting changes:** these were sent only from the home screen. They're now sent from anywhere in the app.
- **Refused changes:** these said only that a change "wasn't saved". They now give the server's reason.

## Planned, not a gap of this sprint

- **Map view and driving-distance routes:** under Integrations, with a maps key.
