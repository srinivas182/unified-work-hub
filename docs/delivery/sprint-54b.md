# Sprint 54B: Phishing and abuse

- **Goal:** close findings 4, 9 and 10 of the [security review](../security/security-review-2026-12.md): our platform can't easily be used to phish or spam, public forms are closed to bots, and phishing that reaches our customers is flagged.
- **Status:** Done.
- **Decision:** [ADR-0152](../adr/0152-phishing-and-abuse.md). Runbook: [SPF, DKIM and DMARC](../operations/email-authentication.md).

## Leader review

| Leader     | What they do                                                                                              | Their gap                                                                                     | What we built                                                                                                                                                   |
| ---------- | --------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Gmail      | "Be careful with this message" banners for unverified senders and name spoofing, with **Report phishing** | Says little about why; nothing for lookalike domains of your own company                      | Plain-words reasons (failed checks, lookalike bank or own domain, brand name on the wrong address, reply-to elsewhere, disguised links) and **Report phishing** |
| Mailchimp  | Automated abuse checks plus human reviewers; accounts suspended when abuse complaints pass a threshold    | Suspensions are automatic and can catch honest senders                                        | A daily cap for new workspaces, a signed **Report it** link on every email, and HQ deciding with the two-person quarantine rule                                 |
| Cloudflare | Email Routing refuses mail failing both SPF and DKIM and honours DMARC; Turnstile human checks            | A sender with `p=none` still gets through unflagged; Turnstile has to be wired into each form | Warnings when those checks fail; Turnstile on every public form, shown only when the server asks                                                                |

## Built

- **Names that imitate banks, government and brands** can't be used for a new workspace or a renamed company, with a friendly way to get a real one set up.
- **No throwaway email addresses** at sign-up and demo booking.
- **Cloudflare's human check** on sign-up, Build my hub, demo booking, the help form, the bug bounty and abuse reports.
- **A daily email cap per workspace:** 300 for new and trial workspaces, 5,000 once paying, HQ can change it. Owners see a notice when it's reached.
- **"Report it" on every email we send for a workspace**, a public report page, and the reports on HQ's Quarantines page with **Ask to quarantine** filled in.
- **A daily cap on AI requests** per workspace and for the public assistant.
- **Phishing warnings in the inbox** with **Report phishing**.
- **SPF, DKIM and DMARC runbook** for the sending domain.

## Verified

- **Names:** banks, digits for letters, "rn" for "m", one-letter slips, government and glued bait words are caught; "Ekasi iT Solutions", "Absalom Plumbing", "Sage Wellness Spa" and "Metaltech Engineering" are not.
- **Domains:** fnb.co.za, secure.absa.co.za and mail.google.com are real; fnb-secure.com, paypa1.com, rnicrosoft.com, capitec-online.net and fnb.co.za.verify-login.ru are lookalikes.
- **Sign-up:** a throwaway address and "Capitec Secure Payments" are refused; an ordinary sign-up goes through; with keys set, no token or a bad one is refused and a good one passes.
- **Renaming:** a company can't become "FNB Secure Payments".
- **Inbox:** a fake FNB email shows failed checks, a lookalike bank, replies elsewhere and a disguised link; a lookalike of the company's own domain is caught; Cloudflare's ARC results are read; an ordinary email shows nothing; reporting marks it and closes the conversation.
- **Sending:** a third email over a cap of two is held and owners see the notice; the next day sending starts again. Emails from our address carry a signed link that only verifies untampered and under a year old.
- **Reports:** a genuine link names the workspace; a forged one is accepted with the same answer but names nobody; finance can look, support can act; eight reports don't quarantine anyone.
- **AI:** the third request over a cap of two is refused; the next day it works.
- **Web:** the inbox warning and Report phishing, and the report page with the human check, tested.

| Check                                 | Result              |
| ------------------------------------- | ------------------- |
| API tests                             | 1203 of 1203 passed |
| PHPStan level 8                       | 0 errors            |
| Turbo build, typecheck, lint and test | 28 of 28            |
| Formatting                            | Passed              |

## Rating

**Ease of use 10/10 · against the leaders 10/10.** Honest businesses never notice; the warnings say exactly what's wrong in plain words; people who get a bad email can tell us in one click.
