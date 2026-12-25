# Competitor review: Sprint 43B, contracts and renewal alerts

Researched on 25 December 2026, from the leaders' own sites, help centres and review sites.

## ContractWorks (Onit)

- **What they do:**
  - a secure contract repository with full-text search and e-signature;
  - automated alerts for milestone dates;
  - email reminders as early and as often as you choose, with a calendar view.
- **Their gap:**
  - a stand-alone repository from $425 a month (Repository plan);
  - an alert is an email, not work with an owner in the tools the team already uses;
  - priced in dollars.

## Juro

- **What they do:**
  - a contract owner for each agreement, with reminders sent to them;
  - reminders at 90 and 60 days, with more granular intervals since April 2025.
- **Their gap:**
  - aimed at legal teams and sold through a demo;
  - the reminder doesn't become a job alongside the rest of the owner's work.

## PandaDoc

- **What they do:**
  - renewal notifications on a date, after completion, or from AI-read dates;
  - a renewals panel, and "transfer data" to start the next contract.
- **Their gap:**
  - renewal notifications are a paid add-on on the Business plan;
  - by PandaDoc's own description it doesn't auto-renew: you make a new contract.

## Others checked

1Password SaaS Manager works out the notice deadline as the end date minus the notice period. That is the rule we use too.

## What we built and why

- **The date that matters:** the notice date (end date minus notice), worked out as you type, so the alert is never a surprise.
- **A job with an owner,** not just an email:
  - "Decide on renewal" lands in the owner's work;
  - the owner and the company owners are told;
  - reminders come a week before and on the day;
  - nobody runs anything by hand.
- **When to hear:** the owner chooses 2 weeks, a month, 2 months or 3 months before the notice date.
- **One tap:** Renew (another term or a new end date) or We won't renew. Renewing closes the job and starts the next round.
- **Auto-renewals handled:** on the end date the contract moves on by itself and the owner is told. A contract that won't renew closes.
- **One register for the business:**
  - running, to decide in 90 days, notice date passed, and the value a year in rand;
  - filters for clients, suppliers, other and ended;
  - quick starts for a lease, a subscription, a retainer and insurance.
- **Signed copy and history:** the signed copy sits behind a short-lived private link, and the history shows who did what and when.

## Gaps we closed in this sprint

- **Fixed lead time:** the first alert came 30 days before the notice date for every contract. Leaders let you choose, and Ironclad recommends 90 to 120 days for negotiation, so the owner now picks 14, 30, 60 or 90 days.
- **Plain history:** changes read "Changed when the owner is told" instead of field names.

## Planned, not a gap of this sprint

- **Reading dates from the signed copy:** AI suggests the dates and notice period, and a person confirms (ADR-0011). This comes with the document AI work.
- **Contracts on the calendar:** notice dates in the Calendar's key dates view.
- **Client IT support contracts in the register:** they keep their own screen for now.
