# ADR-0084: Quarantine a workspace with two people's approval

- **Status:** Accepted
- **Date:** 2026-12-24
- **Sprint:** 31C

## Context

Sometimes a workspace must stop changing while we look: an account looks taken over, someone is sending spam through it, or a legal hold arrives. Pausing (ADR-0021) locks everyone out. That's too blunt when the customer needs to see their work, and dangerous if one HQ account is compromised. Leaders separate the two: Microsoft Intune requires a different admin to approve high-impact actions. Google Workspace suspension keeps data but blocks the person entirely.

## Decision

1. **Quarantined means read-only.**
   - Allowed: signing in and out, looking, downloading, live updates, and incoming webhooks.
   - Refused: every other write, with 423 `workspace-read-only` and a plain sentence.
   - The app shows a red bar saying what's happening.
2. **Background work waits.** A pipe on the job bus puts any job for a quarantined group back on the queue for later:
   - reminders, automations, statements, auto top-ups, supplier webhooks and calendar pushes;
   - replies to customers are marked "held" and go out after release.
   - Exception: work that only receives (mail and WhatsApp coming in, calendar sync, routing what arrives) or reports to HQ keeps running, so nothing is lost.
3. **Two people.** One HQ person (with the pause right) asks, giving the reason, the evidence and the message for the owners. A different person approves; only then does HQ tell the cell. One open request or quarantine per workspace at a time. Pausing and resuming are blocked while one is open.
4. **Lifting is one person, with a note.** It gives access back, it doesn't take it away. The owners get an email when it starts (with HQ's message) and when it ends.
5. **Evidence is kept.** The quarantine row (who asked, who approved, who lifted, when, why, evidence, notes) stays in HQ, and every step is in the HQ audit log and the workspace's own audit log.

## Consequences

- Jobs for quarantined groups retry every 10 minutes. Scheduled jobs that run again anyway may be skipped by their unique lock, which is fine.
- If only one HQ person is available in an emergency, pausing (one person, everyone out) is still there.
