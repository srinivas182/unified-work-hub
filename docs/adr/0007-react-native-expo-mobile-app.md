# ADR-0007: React Native with Expo for the mobile app

- **Status:** Accepted
- **Date:** 2026-12-20
- **Deciders:** Product owner, CTO/architect

## Context

Field staff, owners and supervisors need a fast mobile app with push notifications, camera, signatures, voice notes, offline work during load-shedding and poor signal, and quick fixes without waiting for app-store review. Each company's branding must show after sign-in.

## Decision

React Native + Expo + TypeScript. Expo Router for navigation. A local SQLite store for offline jobs with background sync. Expo Notifications for push. EAS Build for store builds and EAS Update for over-the-air fixes. One store app that loads company branding at sign-in; white-label builds available for enterprise.

## Alternatives considered

- Flutter. Excellent, but Dart prevents sharing logic with the React web app.
- Native Swift/Kotlin. Rejected: doubles mobile effort.

## Consequences

- Roughly 30–40% of front-end logic shared with web (estimate).
- OTA updates must still respect app-store rules (no changing core app purpose).
