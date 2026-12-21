# ADR-0006: React and TypeScript for the web app

- **Status:** Accepted
- **Date:** 2026-12-20
- **Deciders:** Product owner, CTO/architect

## Context

The web app has complex interactive screens: a drag-and-drop workflow builder, unified inbox, dashboards, approval flows. It must share code with the mobile app and be themeable per company.

## Decision

React + TypeScript, built with Vite. Tailwind CSS with an accessible headless component library. TanStack Query for server state. React Flow for the workflow builder canvas. Installable as a PWA. Consumes only the versioned public API.

## Alternatives considered

- Vue/Nuxt. Viable, but smaller code-sharing story with React Native.
- Livewire/Blade. Rejected: not API-first; no mobile sharing.

## Consequences

- Large hiring pool; strong tooling for complex UI.
- Shared packages with mobile (types, validation, API client, tokens).
