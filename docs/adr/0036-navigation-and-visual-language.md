# ADR-0036: Grouped navigation, quick bar and a visual language

- **Status:** Accepted
- **Accepted:** 2026-12-22 by product owner ("Menus can have icon and be groups"; "make all these in order")
- **Date:** 2026-12-22
- **Deciders:** Product owner, CTO/architect

## Context

The review of Sprints 1–20 found the screens text-first. The menu was one list of 27 words with no icons and no groups, and the web app had no menu at all on a phone. Leaders went the other way. monday.com puts favourites at the top of its left pane. Zoho One's sidebar lets people pin apps, and its Quick Nav finds apps, modules and contacts from one search bar.

## Decision

- **Menu groups by what people do:** Work, Decide, People and clients, Automate, and Settings (folded). Each item has an icon. The groups are data (`app/navigation.ts`); permissions still hide what a person can't use.
- **Counts** on items where something waits (approvals, requests to sort), refreshed every minute.
- **Pins:** up to six items at the top. **Icons only:** a narrow menu. Both are kept per browser.
- **Phones:** a bottom bar with Home, My work, Jobs, Inbox and More, on the web and in the phone app (Expo Router tabs, Ionicons from `@expo/vector-icons`).
- **Quick bar (Ctrl K or "/"):** go anywhere by name or by what it does ("permissions" finds Roles), create a job or a workflow, search, or ask the guide.
- **Icons:** Lucide (`lucide-react`, ISC licence) on the web, Ionicons on the phone.
- **Visual language:**
  - Faces (initials in a colour that is stable per person, the same on web and phone).
  - Priority shown as colour, arrow and word, never colour alone.
  - A picture in every empty screen.
  - Icons on dashboard tiles.

## Consequences

- Every new page adds its menu entry with an icon and keywords, and its empty state with a picture.
- Photos for faces come with personal profiles (Sprint 20D).
