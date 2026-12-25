# Competitor review: Sprint 47B-1, My Buddy

Researched on 26 December 2026, from Microsoft's Copilot Cowork and Copilot agent documentation and monday.com's sidekick pages and developer docs.

## Microsoft 365 Copilot (agents and Cowork)

- **What they do:** Cowork carries out multi-step tasks within the person's Microsoft 365 permissions; sensitive actions (sending email, posting, scheduling) show a preview and need approval. Declarative agents must ask before consequential actions.
- **Their gap:** needs a Microsoft 365 Copilot licence; approval only for some actions; agents are built per app.

## monday.com (sidekick)

- **What they do:** an assistant in every workspace that answers with board context and takes actions (updating work, tagging teammates, sending Slack messages); apps add "tools" so sidekick can act for them.
- **Their gap:** actions limited to what monday or a tool exposes; no stated rule that every change waits for a yes.

## What we built and why

- **Every change waits for a yes,** with the exact values shown, and runs as the person through the real API.
- **Every module's actions, generated from the API,** so new modules join without assistant code.
- **South African languages and a name the business chooses,** with a personal nickname, always marked as AI.
- **Private conversations** that even admins can't read.
