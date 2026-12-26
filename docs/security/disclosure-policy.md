# Vulnerability disclosure policy

Sprint 54D ([ADR-0154](../adr/0154-supply-chain-alerts-and-outgoing-calls.md)). The public version is the **Rules** section of the bug bounty page (`https://app.<domain>/security#rules`), which `security.txt` points to as its `Policy`. This page is how we handle reports inside the team.

## What we promise researchers

- **Safe harbour:** if you follow the rules in good faith, we won't take legal action or report you, and we'll say so to anyone who asks.
- **A reply within 3 working days**, and news at least every 2 weeks until it's fixed.
- **A fix** within 30 days for critical and high findings, 90 days for the rest, or a clear reason if we need longer.
- **A reward** for every confirmed finding, and thanks by name in the Hall of thanks if you'd like.
- **Coordinated disclosure:** please give us 90 days, or until the fix is out, before publishing. We'll agree a date with you and can publish together.

## The rules (as on the public page)

- Test only your own accounts and workspaces. Never look at, change or keep other people's information; stop and tell us if you reach any.
- No denial of service, spam, social engineering of our staff or customers, or physical attacks.
- Don't use what you find beyond showing the problem.
- Report through the page or `security@<domain>`, not in public.

## How we handle a report

| Step                                                                  | Who                                                                                          | Within                                    |
| --------------------------------------------------------------------- | -------------------------------------------------------------------------------------------- | ----------------------------------------- |
| Acknowledge, give it a reference                                      | Whoever is on the security rota                                                              | 3 working days                            |
| Reproduce and score (CVSS 3.1)                                        | An HQ admin with security rights                                                             | 5 working days                            |
| If customer data may have been reached                                | Follow the [security compromise runbook](../operations/security-compromise.md) straight away | Same day                                  |
| Fix, with a regression test, through the normal checks                | Engineering                                                                                  | 30 days (critical/high), 90 days (others) |
| Tell the researcher, pay, credit                                      | HQ                                                                                           | When the fix is live                      |
| Note it in the HQ audit log and, if needed, in the next release notes | HQ                                                                                           | When the fix is live                      |

Reports and their status live in HQ → Security reports (Sprint 46B). Only HQ owners and admins can see them, because they describe unfixed problems.
