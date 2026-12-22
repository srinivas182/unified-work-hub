# Acceptance learnings and decisions (Sprint 20)

What the acceptance work taught us, what we changed, and what it means for the rest of the build. This version comes from the automated rehearsal of every walkthrough script (Sprint 19) and the Sprint 20 performance pass. **When Muzi has walked the scripts, his findings are added to the first table and the open questions are answered here.**

## What we found and changed

| Found                                                                                                                                   | Where         | Changed                                                                                                                                |
| --------------------------------------------------------------------------------------------------------------------------------------- | ------------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| A company owner who raises a big quote can't approve it, so Muzi stood in at step 1, then was asked again at step 2 for the same quote. | Script A      | One answer when the same person is asked at consecutive steps (ADR-0034).                                                              |
| **Requests to sort** fetched each request's email and jobs one by one.                                                                  | Script C      | Loaded together; held by a test.                                                                                                       |
| Field staff couldn't send ideas or issues, or choose dark mode, on the phone.                                                           | Script D      | **Ideas and issues** on the phone; light/dark saved to the account.                                                                    |
| The phone fetched the same company's job types once per job while saving work for offline (up to 30 identical calls on a slow line).    | Script D      | Asked once per company.                                                                                                                |
| The screens added since Sprint 12 had no query budget as work grows.                                                                    | Performance   | Jobs, a job's page and links, clients, ideas, workflows, approvals, inbox, routing rules, preferences and setup packs held flat in CI. |
| AI drafting defaulted to an older model.                                                                                                | Configuration | Default is now the current Sonnet model (`UWH_AI_MODEL` still overrides).                                                              |

## Decisions for the rest of the build

1. **Every sprint extends the rehearsal.** Each new business module (CRM, quotes and invoices, purchasing, projects, service desk, HR) adds its main scenario to the acceptance workspace and to `RehearsalTest`. The workspace stays the place Muzi tries new work, and staging can be rebuilt from scratch at any time.
2. **Lists get a query budget when they're built.** A new list or detail screen is added to the "as work grows" query budget test in the same pull request. Published contracts used in lists offer a batch lookup from the start (like `Jobs::findMany`).
3. **The phone keeps up in the same sprint.** Anything field staff use on the web (job forms, approvals, timesheets in Sprint 24, leave in Sprint 26) ships on the phone in the same sprint, with device screenshots from the EAS preview build once its secrets are set.
4. **Approval rules stay data.** Beyond ADR-0034 we add no special cases. "Confirm twice" or "skip a step under an amount" become per-rule settings only if a customer needs them (ADR-0008).
5. **Feedback drives the backlog.** From Sprint 21, each sprint starts by reading the idea board's top votes and open issues. Anything we pick up is marked **Planned** with a reply.
6. **Acceptance is repeated, not one-off.** The scripts become the checklist for the Sprint 31 security checkpoint and the pilot (Sprints 48–50), with new scripts added as modules arrive.

## Candidates waiting for Muzi's walkthroughs

These are not built. We'll decide after the walkthroughs, by idea-board votes.

| Candidate                                                        | Why                                                                       | Would fit in       |
| ---------------------------------------------------------------- | ------------------------------------------------------------------------- | ------------------ |
| Approve several requests at once on the phone                    | Group owners with many small approvals; Bitrix24 offers it.               | Sprint 21 (small)  |
| A "what happens next" line for the person who asked for approval | Lerato didn't see her quote in "Waiting for me" (correctly); is it clear? | Sprint 21 (small)  |
| Charging between companies (Julocode ↔ Ekasi work orders)        | Depends on Muzi's answer in script B.                                     | Sprints 22 and 25  |
| Voice notes on tickets (sample idea on the board)                | Faster than typing on site.                                               | Sprint 24 or later |

## Open questions for Muzi

- Are Ekasi's words right ("Ticket", "Quoted", "Call-out")? And Julocode's?
- Are the approval limits right (quotes from R100 000, purchases from R20 000)? Are the time targets right?
- Do the companies charge each other for work orders today, and how?
- Which baseline measures does he agree to ([baseline-measures.md](baseline-measures.md))?

## Milestone M4 sign-off

Sprint 20 is done when Muzi accepts the full journey on staging. At the sign-off session:

- [ ] Scripts A–D walked with each company and field staff (observer sheets filled in)
- [ ] Findings added to the first table above; fast fixes made; the rest decided
- [ ] Group rules and baseline measures agreed
- [ ] Muzi confirms: "the full journey works for my companies on staging"

## Secrets needed on staging

To be given as secrets (in the hosting provider's or GitHub's secret store), never in chat or in the repository. Without them, those features stay off or fall back to forwarding addresses and email.

| Secret                                                                    | For                                                                                                                   |
| ------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------- |
| `DIGITALOCEAN_TOKEN`                                                      | Building staging with Terraform                                                                                       |
| Cloudflare API token and zone                                             | DNS, HTTPS and custom domains at the edge                                                                             |
| `UWH_MICROSOFT_CLIENT_ID` / `_SECRET`, `UWH_GOOGLE_CLIENT_ID` / `_SECRET` | Connecting mailboxes and calendars. Register the calendar redirect `https://app.<domain>/api/v1/calendar/oauth/relay` |
| `UWH_WHATSAPP_APP_SECRET`, `UWH_WHATSAPP_VERIFY_TOKEN`                    | WhatsApp Cloud API webhooks. Approve the templates `uwh_approval_request` and `uwh_morning_summary` in Meta           |
| `REVERB_APP_ID` / `_KEY` / `_SECRET`                                      | Live updates                                                                                                          |
| `UWH_ANTHROPIC_API_KEY`                                                   | Drafting workflows, setup and routing suggestions (off when empty)                                                    |
| `UWH_TRANSCRIBE_URL` / `_API_KEY`                                         | Voice notes to text (off when empty)                                                                                  |
| Expo/EAS token                                                            | Preview builds for the phones in the walkthroughs, and device screenshots                                             |
