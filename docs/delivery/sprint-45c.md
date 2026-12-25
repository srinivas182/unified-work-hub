# Sprint 45C: OneDrive, Google Drive and single sign-on

- **Goal:** Work with the files people already keep in Drive. Let companies sign in with their own work accounts.
- **Status:** Done.
  - Decision: [ADR-0129](../adr/0129-drives-and-single-sign-on.md).
  - Previews: [previews/sprint-45c](previews/sprint-45c/).

## Leader review

| Leader     | What they do                                                                                 | Their gap                                                    | What we built                                                                                                        |
| ---------- | -------------------------------------------------------------------------------------------- | ------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------- |
| Slack      | SAML single sign-on, required or optional; owners can bypass it with a password.             | SAML endpoints, certificates and attribute mapping are hard. | OpenID Connect with Entra ID, Google Workspace or Okta presets, steps in plain words, a test, the same owner bypass. |
| monday.com | Add files to items from Google Drive, Dropbox, Box, OneDrive or SharePoint.                  | Copying files into folders by rule needs Zapier.             | Drive files on jobs as live links, and every invoice saved to the company folder, built in.                          |
| ServiceM8  | Phone app attaches files from cloud storage when emailing; folder automation through Zapier. | No built-in "save every invoice to our Drive".               | Invoice and credit note PDFs saved by month, with a list, a plain reason and "Try again".                            |

Details in the [competitor review](competitor-reviews/sprint-45c-drives-sso.md).

## Built

- **OneDrive and Google Drive module:**
  - each person connects their own Drive (Preferences, or straight from the picker);
  - "Add from Drive" on a job browses folders and searches, and attaches ticked files as links;
  - Integrations → "Save invoices to Drive" puts every issued invoice and credit note into a chosen folder, by month.
- **Company sign-in** (Settings → Security, owners):
  - Microsoft Entra ID, Google Workspace, or any OpenID Connect provider;
  - the redirect address to copy, and a test run;
  - on, "only way in" for the company's domains (owners keep their password), trust the provider's two-step, and new people from the domains join with a set role.
  - The sign-in page shows the company button, and offers it as soon as a work email is typed.
- **Billing contract:** `SalesDocuments::issuedPdf` gives the issued PDF, for the invoice copies.

## Verified

- **Drives:**
  - browse OneDrive, folders first;
  - search;
  - folders and deleted files can't be attached;
  - attaching the same file twice keeps one link;
  - other companies can't see or attach;
  - only the person who attached a file, or an owner, removes it;
  - each person's Drive is only theirs.
- **Invoice copies:**
  - issuing an invoice saves its PDF to Google Drive in a month folder, with the address in the list;
  - when Drive refuses access, the copy fails with a plain reason and the connection asks to be connected again;
  - after connecting again, "Try again" saves it.
- **Company sign-in (Entra ID):**
  - sign-in works, and our two-step is skipped when trusted;
  - refused: another issuer, another audience, an address outside the domains, a non-member with joining off, an expired state;
  - "only way in" refuses the password only after it's checked, and owners still get in;
  - new people join with the set role;
  - `common`, private and http issuers and gmail.com domains are refused;
  - the owner's test works;
  - only owners and group admins manage it;
  - other workspaces see nothing.
- **Checks:**

  | Check                                 | Result              |
  | ------------------------------------- | ------------------- |
  | API tests                             | 1009 of 1009 passed |
  | PHPStan level 8                       | 0 errors            |
  | Turbo build, typecheck, lint and test | 28 of 28            |
  | Formatting                            | Passed              |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **Staff:** attach the latest plan from OneDrive in two taps, and it opens in Drive.
- **Accountants:** every invoice is in the company's folder without anyone remembering.
- **Owners:** company sign-in takes three fields for Microsoft and a test run, and nobody gets locked out.

## Planned, not in this sprint

- **SAML 2.0 and SCIM** (automatic removal when someone leaves).
- **Dropbox**, and Drive files on clients.
- **Google's restricted-scope verification**, before Google Drive browsing opens to everyone (go-live task, Sprints 49–50).

## Still to come in Sprint 45

- **45D:** the SARS e-invoicing (Peppol) add-on, if SARS's rules are final.
