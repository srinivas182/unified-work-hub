# UX principles

> Status: **Proposed** (Sprint 1). Every screen and every pull request with UI is checked against these principles.

**North star:** every owner, staff member and guest should feel _"I don't need a consultant. I can do this myself."_

## 1. Show each person only what matters to them

- Every role lands on its own home: group owner (all companies), company owner (company dashboard), supervisor (team by risk), staff ("My work"), guest (their job only).
- Hide what a role can't use instead of showing it disabled.

## 2. If you can use WhatsApp, you can use the Hub

- Familiar patterns: lists, chat threads, big buttons, plain words.
- Phone-first layouts; one-thumb reach for primary actions.
- Clients never need to download an app; WhatsApp and web links are enough.

## 3. Never leave anyone stuck

- A guide is available on every screen: explain, "show me", "do it for me" (with confirmation).
- Empty states teach: every empty list explains what goes there and offers the first action.
- Errors say what happened and what to do next, in plain language.

## 4. Plain language, the customer's words

- No jargon in the UI ("time target", not "SLA"; "approve", not "authorise workflow transition").
- Companies can rename things ("matter" instead of "job"). The UI uses their words everywhere.

## 5. Safe to change

- Every change shows a preview or plain-English summary first.
- Undo is always available for configuration; destructive actions need confirmation and are logged.
- AI suggestions are clearly marked as drafts.

## 6. Fast and light

- Target: first meaningful screen under 2 seconds on a mid-range Android phone on 3G.
- Works offline for field work; syncs automatically; shows clearly what is waiting to sync.
- Minimal data use: compressed images, lazy loading, no autoplay media.

## 7. Their brand, not ours

- Company logo, colours and domain at sign-in and throughout; clients see the company, not Unified Work Hub.
- Design tokens make theming a configuration, not a code change.

## 8. Accessible to everyone

- WCAG 2.2 AA: contrast, keyboard navigation, screen reader labels, focus states, text scaling.
- Never rely on colour alone (status uses colour + label + icon).

## Ease-of-use test (every sprint)

For the sprint's main task, recruit at least two people who match the target role and have not used the feature. Success = they complete it **without help** in a reasonable time. Results are recorded in the sprint review.
