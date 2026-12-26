# ADR-0152: Phishing and abuse

- **Status:** Accepted
- **Date:** 2026-12-27
- **Sprint:** 54B
- **Source:** findings 4, 9 and 10 of the [security review](../security/security-review-2026-12.md).

## Context

The review found three ways the platform could be misused or could let harm in:

- **It could be used to phish.** Anyone can sign up free, name a workspace "FNB Secure" and send "invoices" from our servers with a payment link. Nothing limited how much a new workspace sent, and the people who received it had no way to tell us.
- **Public forms were open to bots.** Sign-up, demo, help and report forms had rate limits per address and a honeypot field, but no human check, no block on throwaway email services, and nothing capping our AI bill.
- **Phishing reaching our customers wasn't flagged.** The inbox showed every email the same way, including a fake bank asking a bookkeeper to "unlock" an account.

## Decision

1. **Names that imitate banks, government and big brands are held.**
   - `Lookalike` folds the tricks phishers use (other alphabets and accents, digits for letters, "rn" for "m", punctuation, glued words such as `fnbsecure`) and compares against South African banks and payment companies, government bodies (SARS, SASSA, SAPS, Home Affairs…) and brands people trust in email.
   - Banks, payments and government match anywhere in a name. Other brands only match with a phishing word beside them ("support", "billing", "verify"…), so "Sage Wellness Spa" and "Absalom Plumbing" are fine.
   - Self sign-up, demos and renaming a company or workspace refuse such a name, and say how to get it set up after a check with us. A workspace that already is the brand can use it.
2. **No throwaway email addresses** at sign-up, social sign-up and demo booking (`DisposableEmail`, about 100 common services and their sub-domains).
3. **Cloudflare's human check on public forms.** Route middleware `human-check` on sign-up, Build my hub, demo booking, the help form, the security bug bounty and abuse reports. It's asked for only when HQ has set the keys; the forms show the box when the server asks.
4. **A daily email cap per workspace.**
   - Listens to every email Laravel sends inside a workspace (`MessageSending`), so nothing goes round it.
   - New, trial, unpaid and package-less workspaces: 300 recipients a day. Paying: 5,000. HQ can set a workspace's own number (`email_daily_limit` on its package).
   - Over the cap the email is held, owners see a notice, and sending starts again the next day.
5. **"Report it" on every email sent from our address.**
   - A footer link and an `X-Report-Abuse` header carry a reference to the workspace, signed with the edge key that cells and the control plane share.
   - The public page takes the reason, optional details and an optional email, behind the human check. The answer is the same for a forged link.
   - HQ sees reports on the Quarantines page with the workspace and how many reports it has had in 30 days, and can start a quarantine request with the evidence filled in. **Reports never quarantine by themselves**, so they can't be used to knock a business offline; the two-person rule (ADR-0084) still applies.
   - Handled reports are deleted a year later.
   - Emails sent from a company's own mailbox or domain don't get the link: their provider handles abuse.
6. **A daily cap on AI requests** (`MeteredLanguageModel`): 1,000 a day per workspace, 3,000 a day shared by the public website's assistant and HQ.
7. **Phishing warnings in the inbox** (`MailSafety`), in plain words above the email:
   - the sender checks failed (our receiving server's SPF, DKIM and DMARC result, including Cloudflare's ARC results);
   - the address imitates a bank or brand, or the company's own domain;
   - the name says a brand but the address isn't the brand's;
   - replies would go to a different domain;
   - a link shows one site but goes to another.
     Nothing is hidden or deleted. **Report phishing** marks the email for colleagues, closes the conversation and is audited.
8. **SPF, DKIM and DMARC** for our sending domain: a [runbook](../operations/email-authentication.md) from watching (`p=none`) to rejecting (`p=reject`).

## Alternatives considered

- **Hold suspicious sign-ups for review instead of refusing.** Kinder to the rare real bank, but it leaves a phishing workspace half-made. Real banks and government bodies are set up by us anyway.
- **Quarantine automatically after several reports.** Faster, but a competitor could report a business offline. A person decides.
- **Count only email to outside addresses.** More precise, but needs a lookup on every email. A cap on all of a workspace's email is simpler and still stops bulk sending.
- **Machine-learning phishing filters.** Gmail and Microsoft already filter connected mailboxes; for forwarding addresses, clear rules with plain-words reasons are explainable and testable now.

## Consequences

- A small business sending more than 300 emails a day during its trial waits until the next day or chooses a package. The notice says so.
- The lists (brands, throwaway services) need an occasional update; they live in code with tests.
- The test suite runs these checks with the keys off and the caps at their defaults; their own tests switch them on.
