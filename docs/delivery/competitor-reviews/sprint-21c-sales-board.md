# Competitor review: Sprint 21C, the sales board

## What the leaders do

- **Pipedrive** (the standard for pipelines):
  - Stages from first contact to won or lost.
  - Cards show title, contact, value, label and owner.
  - A "rotting" setting highlights deals that haven't been updated, set per stage behind the pipeline's edit pencil, next to the stage's chance of winning.
  - Several pipelines per account.
- **HubSpot and Zoho CRM:** deal boards with forecasting. Zoho adds "Blueprint" to enforce stage steps, which takes setting up.
- **monday.com CRM and Bitrix24:** kanban boards with automations and AI agents for follow-ups.

## Gaps

- Stage settings are hidden in edit screens.
- The forecast is a separate report.
- Follow-ups need an automation to be built.
- Pipedrive won't save a deal without a contact.
- None of them ties deals to jobs and WhatsApp for a group of companies.

## What we built

- A board that works on day one, with each stage's value, deal count and chance shown as a bar.
- "Likely to close" (value × chance) at the top.
- Stuck deals glow with "Quiet N days", and owners get one reminder per stage.
- Stages edited as sentences: "Quote sent wins 50% of the time. It counts as stuck after 7 quiet days, and the owner is reminded after 3 days."
- Drag to move, or use the keyboard's "Move to". Won and Lost are drop zones, and Lost asks why.
- Quick add without a client (link one later). Deals show on the client's page.
