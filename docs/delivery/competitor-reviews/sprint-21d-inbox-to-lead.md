# Competitor review: Sprint 21D, inbox to lead, and follow-ups on WhatsApp

## What the leaders do

- **HubSpot:**
  - Logging rules capture leads from a personal inbox (public beta).
  - WhatsApp Business is coming into HubSpot (public beta).
  - AI suggests deal updates and follow-ups after meetings.
- **Zoho CRM:** leads from web forms and email parsing; WhatsApp through partner extensions.
- **Pipedrive:** a leads inbox; WhatsApp needs an add-on.

## Gaps

- WhatsApp is new or an add-on.
- Making a deal from a message means retyping it.
- Reminders reach the salesperson by email or the app, not on WhatsApp where they already are.
- AI suggestions are tied to expensive tiers.

## What we built

- **"Make a lead"** on any email or WhatsApp. The AI suggests what they need, the client's name and a value (only if one was mentioned). The person checks and adds it, and nothing is saved before that (ADR-0011).
- **Works without AI too:** the subject, sender name and an amount in the message ("R38 000") fill the form.
- **The client is found or added** by their email or number, so the client's page shows the message and the deal together.
- **Follow-up reminders also go to the owner on WhatsApp,** with "Done, followed up" and "Remind me tomorrow" buttons. Only the owner's verified number counts.
