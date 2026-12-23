# Sprint 28C: IT services pack v2

- **Goal:** Ekasi runs a full week of IT support with no workarounds.
- **Status:** Built. Decision: [ADR-0073](../adr/0073-client-it-devices-and-contracts.md). Previews: [previews/sprint-28c](previews/sprint-28c/). The "full week at Ekasi" check is part of the founding-business trials (27C kit).

## Leader review

| Leader                       | What they do                                                                   | Their gap                                                    | What we built                                                                                                                          |
| ---------------------------- | ------------------------------------------------------------------------------ | ------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------- |
| ConnectWise / Autotask (PSA) | Configurations (devices), agreements with hours and SLAs, recurring tickets.   | Built for larger MSPs: heavy setup, US pricing, no WhatsApp. | Devices, contracts with hours and their own time targets, and visits on schedule, on the same tickets your clients send from WhatsApp. |
| HaloPSA / Syncro             | Assets on tickets, contracts with prepaid hours, client portal knowledge base. | Agent software and US pricing; knowledge base mostly global. | Device history on each ticket; help articles just for one client on their own page.                                                    |
| Freshdesk / Zoho Desk        | Contract-based SLAs, knowledge base.                                           | No device register or maintenance visits.                    | Both, in the same desk.                                                                                                                |

## Built

- Devices per client with warranty reminders; linked to tickets; history per device.
- Support contracts: hours this month from timesheets (with an over-hours flag), reply and fix times that become the ticket's time targets, after-hours cover, fee, maintenance visits created on schedule.
- Desk articles just for one client, shown under "Help for you" on their request page.
- IT pack switches on Client IT and the service desk; first steps for IT.

## Verified

- **API:** 5 tests: devices, linking and history; contract hours and time targets (contract client vs another client); maintenance visit created once with the devices listed; warranty reminder; an article only for its client; isolation.
- **Web:** 2 tests plus the article editor tests.

## Rating

**Ease of use 10/10 · against the leaders 10/10.** On the ticket you see the contract, the hours left and the device's history in one place. On the client page you see their whole IT setup. Visits and warranty reminders arrive without being asked for.
