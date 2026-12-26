# Sprint 53H: The right visual for each number

- **Goal:** Each number has a visual that fits it, coloured by what it means, on web and phone.
- **Status:** Done. Next: 53G, the role-by-role walkthrough.
  - Decision: [ADR-0147](../adr/0147-the-right-visual-for-each-number.md).
  - Previews: [previews/sprint-53h](previews/sprint-53h/) (sample data; the phone shots are from the real app built for the web).

## Leader review

| Leader                      | What they do                                   | Their gap                                                  | What we built                                                                                                    |
| --------------------------- | ---------------------------------------------- | ---------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------- |
| Xero, Zoho Desk and Onfleet | Mix bars, lines and donuts on their dashboards | Charts live on dashboards; donuts are hard to read exactly | Nine kinds of visual chosen by the kind of number, on every work page, colour-blind-safe and coloured by meaning |

Details in the [competitor review](competitor-reviews/sprint-53h-visuals.md).

## Built

- **Tiles with history** get a small trend line and "▲ 12% vs last week". It shows in green or red depending on whether that direction is good.
- **Shares** become meters with the target marked. For example, billable 74% against 75% shows amber.
- **Money over time** is a line with a soft area: invoiced, quotes sent, won, ordered, claimed and net pay.
- **Weekly counts** stay as bars, with this week in full colour.
- **One whole in parts** is a segmented bar, for example:
  - what's owed by how late (green, amber, red);
  - tickets and messages by channel;
  - payroll money;
  - jobs by priority;
  - deals and repairs by stage.
- **True steps** are a funnel: partner referral to signed up to paying. It says how many carried on from each step.
- **People** are a ranked list with faces (hours by person). Pages are ranked too (most-read help articles).
- **Project progress** is a list of meters.
- **Dates coming up** are a timeline: leases ending, contract notice dates, vehicle papers and certificates expiring. Each says how many days away it is.
- **Busy times** are a heatmap of weekday by hour (bookings, visits), naming the busiest hour.
- **Pilot results:** shares before and now as dumbbells, marked "better" or "worse".
- **The phone** draws all of these too, with the tiles first.
- **Also fixed:** the visit board's grid lines and the go-live ring used colour variables that didn't exist.

## Verified

- **Tiles:** a tile gets its eight-week trend and change; jobs by priority is a segmented bar.
- **Targets:** billable shows its 75% target.
- **Timelines and heatmaps:**
  - A lease's notice date lands on the timeline in amber.
  - The bookings heatmap is 7 days by 12 hours.
- **Web visuals:**
  - The meter reads its target and tone in words.
  - The change is coloured by direction.
  - Segment shares appear in the legend.
  - The funnel gives step-to-step carry-on.
  - The heatmap names the busiest hour, and the timeline gives days away.
  - The dumbbell says "better".
- **Phone visuals:**
  - The meter reads its target.
  - Segment figures and shares, and funnel carry-on, are read out.
  - Timeline dates say how far away they are.
- **Palette:** all checks pass in dark mode. In light mode the only warning is contrast, which the legend values cover.
- **Checks:**

  | Check                                 | Result              |
  | ------------------------------------- | ------------------- |
  | API tests                             | 1130 of 1130 passed |
  | Phone tests                           | 86 of 86            |
  | PHPStan level 8                       | 0 errors            |
  | Turbo build, typecheck, lint and test | 28 of 28            |
  | Formatting                            | Passed              |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

## Planned

- **53G:** role-by-role walkthrough on web and phone.
- **Maps** for visits by area, once a map provider is connected (Integrations).
