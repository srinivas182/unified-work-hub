# ADR-0071: Deliveries: dispatch board and proof of delivery

- **Status:** Accepted
- **Date:** 2026-12-24
- **Sprint:** 28B-1

## Context

Logistics companies need to plan collections and deliveries, hand them to drivers and prove each handover. Leaders (Onfleet, Tookan, Track-POD) offer dispatch and proof of delivery. Onfleet is priced for larger fleets. Tookan charges per task and sells route optimisation and other basics as paid extras. Drivers in South Africa often have no signal.

## Decision

A new optional module, **Deliveries** (`app/Modules/Delivery`, off by default; the logistics pack switches it on):

1. **Stops on jobs.** A load has a collection and a delivery: address, place, contact, time window, day and driver. Each delivery gets a 4-digit code for the receiver.
2. **Dispatch board.** Each day shows a column per driver, plus the stops nobody has yet. Stops are dragged to a driver and to a place in the list. "Give to" on each card does the same without dragging (keyboard and touch). **Route order** sorts a driver's day: time windows first, stops in the same area together, and a load always collected before it is delivered. Ordering by distance needs a maps connection and is not included.
3. **Proof**, in company settings (Settings → Modules): a photo at each stop, and the receiver's signature and name at deliveries (both on by default); the receiver's one-time code (off by default). The signature is drawn with a finger and stored as path data (M/L commands and numbers only, checked when it is saved), then drawn as an SVG. The phone's location is stored only when the phone sends it.
4. **Driver app.** "My run" lists the day's stops in order, with Navigate (maps) and Call. Proof is sent at once, or kept with its photos and sent when there is signal; the phone's own id makes a resend count once. The run is kept on the phone, so it opens with no signal. When a load's last stop is done, the job is done. A stop that couldn't be done records why.

## Consequences

- Dispatch, proof and route order are all in the module: no per-task charge and no paid extras.
- Tracking links, ETAs by WhatsApp and fleet reminders follow in 28B-2. The receiver's code reaches them through that tracking message; until then the dispatcher can read it on the delivery and share it.
