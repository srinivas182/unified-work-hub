# ADR-0073: Client IT: devices, support contracts and maintenance visits

- **Status:** Accepted
- **Date:** 2026-12-24
- **Sprint:** 28C

## Context

Ekasi iT Solutions supports clinics, schools and small offices. In acceptance and in Sprints 25A–25D the gaps were clear:

- technicians could not see a client's devices or what happened to each one before;
- contract hours were counted by hand;
- Gold and Silver clients got the same time targets as everyone else;
- maintenance visits lived in a diary;
- the help articles were the same for every client.

## Decision

A new optional module, **Client IT** (key `devices`). The IT services pack switches it on with the service desk.

1. **Devices per client.** Each device has a name, kind, make and model, serial number, site, who uses it and warranty dates. Devices are never used to store passwords; the form says to use a password manager. A ticket links to the client's devices, and each linked device shows the earlier tickets about it. A reminder goes to managers 30 days before a warranty ends and on the day.
2. **Support contracts.** A contract has a plan, hours included a month, reply and fix times, after-hours cover, a fee, dates and a maintenance schedule.
   - **Hours this month** come from timesheets on the client's jobs in that company (`JobHours::minutesBetween`); the contract shows when the client goes over.
   - **The contract's reply and fix times become the ticket's time targets.** Targets now asks every service tagged `uwh.target-overrides` (`TargetOverrides::minutesFor`); the matching rule still decides pausing and escalation.
3. **Maintenance visits.** Every _N_ months a visit job is created for the client on the day, with their devices listed and the chosen technician as owner. The next date then moves on. A scheduler table (`devices_due`) works like the other reminders.
4. **Help just for one client.** A Desk article can be for one client (`client_id`). It is left off the public help page and shown on that client's own request page under "Help for you".

## Consequences

- Billing the hours over a contract stays with Time → Bill (Sprint 27A billing modes). The over-hours flag shows when to do it.
- The override hook is generic: other modules (for example property leases) can set time targets the same way.
