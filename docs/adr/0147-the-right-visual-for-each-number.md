# ADR-0147: The right visual for each number

- **Status:** Accepted
- **Date:** 2026-12-26
- **Sprint:** 53H
- **Builds on:** ADR-0146 (numbers on every page), Sprint 20B (charts).

## Context

After Sprints 53A to 53F, every page had numbers, but almost every chart was a bar chart beside a bar list. Muzi asked for visuals that suit each number, coloured according to what it means.

## Decision

1. **The insight answer carries hints; the screen picks the visual.** Every hint is optional, so older answers still draw as before.
   - **A tile with history:** a series that names its `kpi` gives that tile its last eight weeks (`spark`) and the change against last week (`delta`), added by `Insight::decorate`.
   - **A percent tile** is drawn as a meter. `target` marks the goal: billable 75%, units let 95%, delivered first time 95%, checks done 95%, help found helpful 80%, win rate 35%. The tone turns amber below the target.
   - **Money over time** (unit `rands`, or `kind: line`) is drawn as a line with a soft area. Other weekly counts stay as bars, with this week in full colour and earlier weeks lighter.
   - **A split's `kind`:**
     - `segments`: one whole in up to six parts, with a legend carrying each figure and share.
     - `funnel`: steps in order, with how many carried on from the step before. Used only for true steps, such as referral to sign-up to paying.
     - `ranked`: people get faces when `people` is set.
     - `meters`: each row is a share of 100, such as project progress.
     - Plain bars are the default.
   - **`timeline`:** dates coming up, such as leases ending, notice dates, vehicle papers and certificates expiring. Past dates are red, dates within 30 days are amber.
   - **`heatmap`:** weekday by hour over the last eight weeks, for bookings and visits. One hue, darker means busier, and the busiest hour is named.
   - **Before and after:** pilot results show shares as a dumbbell: two dots joined, with "better" or "worse" in words.
2. **Colour by meaning:**
   - **Status colours** (green, amber, red) are only for a number against a target or limit, and always come with words.
   - **Named parts** use six categorical slots in a fixed order: blue, orange, aqua, yellow, magenta, green. A part keeps its colour on every page. The palette was checked with the colour-blindness and contrast validator in light mode (on white) and dark mode (on the app's navy surface). Every check passes, except the light-mode contrast warning, which the always-visible legend values cover.
   - **"How much"** uses one blue ramp, light to dark.
   - **Emphasis:** this week stands out and earlier weeks are lighter; the leader in a ranked list stands out and the others are grey.
   - The company's brand colour stays on buttons and navigation, so charts never clash with it.
3. **Not used:**
   - pies, donuts and speedometer gauges, because angles and slices are misread; meters and segmented bars do the job;
   - 3D;
   - two-axis charts;
   - colour as the only carrier of meaning.
4. **The phone** draws the same hints with its own components (`Viz.tsx`), and the tiles stay first.

## Consequences

- A module gets a better visual by adding one hint; no screen code changes.
- Maps (visits by area) need a map provider and key: planned under Integrations.
- Fixed: two existing screens referred to colour variables that don't exist (the visit board's grid lines, the go-live ring). They now use the design-token variables.
