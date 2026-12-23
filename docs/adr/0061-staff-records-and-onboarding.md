# ADR-0061: Staff records with onboarding and leaving checklists built on job checklists

- **Status:** Accepted
- **Date:** 2026-12-23
- **Sprint:** 25D

## Context

Sprint 25's last "done when" is that a new hire's onboarding is tracked. Leaders (BambooHR, Sage HR in South Africa, HiBob, Personio) keep employee records with onboarding checklists, role-based templates, preboarding before day one and progress reports. Onboarding is often on a higher plan (BambooHR keeps it in its Advantage plan), it sits in a separate HR tool from the work itself, and many tools collect far more personal data at the start than is needed to run the work. Sprint 26 brings HR and leave; payroll details come with the payroll module.

## Decision

1. **A Staff module** (`staff_records`, company-scoped with RLS) keeps only what runs the work: name, job title, team, manager, employment type, start date and last day, a work email or cell, and a first-day note (where and when to arrive). No ID numbers, salary, bank details, address or next of kin (those come with HR and payroll, under their own rules).
2. **Who sees what:** `staff.record.manage` (owners, company admins, HR) keeps a company's records; managers see their own team read-only; everyone sees their own record (`/staff/me`). Contact details and the first-day note show only to those three.
3. **Onboarding and leaving are jobs built from the company's checklists** (Sprint 20G, `Work\Contracts\Jobs::checklists`, `applyChecklist`). Adding a starter with a checklist makes an "Onboarding: name" job (type `onboarding`) owned by the manager, with each task due its days from the start date. Checklists can now hold days _before_ a start date (−60 to 365); on an ordinary job a negative day is due today. "Is leaving" sets the last day and makes a "Leaving: name" job the same way. Progress (done, total, late) comes from `Jobs::taskProgress`.
4. **Invite in the same step.** With a work email or cell, the starter is invited with the baseline `staff` role (`Identity\Contracts\Invitations::inviteStaff`); a cell number gives a WhatsApp link to send. Keeping staff records stands in for "invite" **for the staff role only**: Identity's role check lets them give the baseline staff role without holding all its access, and nothing more. When the invite is accepted (`InvitationAccepted`), the record links to the new account.
5. **Status in plain words:** "Starts Mon 11 Jan · in 6 days", "Settling in · 3 of 8 done", "Working here", "Leaving · last day Fri 29 Jan", "Left".
6. Changes are audited (`staff.record.created`, `updated`, `invited`, `leaving`, `joined`). Module actions: `staff.add-starter`, `staff.find`, `staff.start-leaving`.

## Consequences

- Onboarding runs where the work already happens: tasks show on My work, the calendar and the job board, with time targets and reminders.
- The new starter sees their first day and tasks as soon as they accept the invite, before day one.
- Tasks in a checklist all go to the manager; giving some to the new starter or IT automatically needs a "who" on checklist tasks (later). Leave, documents to sign and HR details come in Sprint 26.
