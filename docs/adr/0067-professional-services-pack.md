# ADR-0067: Professional services pack: key dates, FICA documents, one-step billing

- **Status:** Accepted
- **Date:** 2026-12-24
- **Sprint:** 27A

## Context

Attorneys, accountants and consultants need matters with dates that mustn't be missed, FICA documents from clients, and time turned into invoices. Leaders: Clio centralises matters, client communication, documents, time and billing, starting at $39–49 a user a month and rising to $149; it isn't South African (no SARS dates, prescription rules, FICA or rand billing) and reviewers find its add-on pricing disjointed.

## Decision

1. **Key dates on any job** (Work module, `work_key_dates`): label, kind (SARS, prescription, court, filing, other), date, reminder days (default 14, 3 and 1). Reminders go to the job's owner and watchers at 07:00 SAST, once per reminder day, and stop when the date is marked done. A **Key dates** page lists every open date across the jobs a person can see, overdue first, grouped by week; the phone has the same list.
2. **Dates worked out by rule, not typed from memory** (`App\Support\Dates\SarsDates`): EMP201 by the 7th, VAT201 on the last business day of the month after the period, provisional tax on the last business day of August and February, all moved to the business day before a weekend or public holiday; prescription under the Prescription Act s11 (3, 6, 15 or 30 years). Dates SARS announces each year (filing season) are not guessed. South African public holidays now live in `App\Support\Dates\SouthAfricanHolidays`, shared by Leave and Work.
3. **FICA documents** (Clients module, `client_documents`, new permission `clients.documents.manage` for owners, admins and finance): ask for ID, proof of address, CIPC registration, directors' IDs, tax number or a bank letter; the client gets an email (or the link is copied to WhatsApp) to a private page that works for 30 days without an account, where they photograph or upload each document and see their open matters and the next key date. Staff view (five-minute signed link), accept, or send back with a reason the client sees. Proof of address and bank letters are asked for again automatically 12 months after acceptance.
4. **Bill this matter in one step** (Time module): each job is billed by the hour (the default), a fixed fee once, or a monthly retainer. A fee covers the hours worked so they aren't billed twice; deleting the invoice frees the fee to bill again.
5. **The pack** ("Professional services: attorneys, accountants and consultants") adds job types Matter, Tax and compliance and Consultation, and states up front that trust accounting isn't included.

## Consequences

- Construction, property and logistics packs reuse key dates (completion dates, lease renewals, licence expiries) and fixed-fee billing.
- FICA documents are personal information: private disk, signed links, owners/admins/finance only, kept by retention settings, never sent to AI.
- Trust accounting stays out of scope until a firm in the founding group needs it.
