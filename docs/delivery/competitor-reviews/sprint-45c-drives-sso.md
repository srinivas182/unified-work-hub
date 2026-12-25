# Competitor review: Sprint 45C, OneDrive, Google Drive and single sign-on

Researched on 25 December 2026, from Slack, monday.com and ServiceM8 help pages.

## Slack (single sign-on)

- **What they do:**
  - SAML single sign-on through the identity provider of the company's choice;
  - SSO can be required or optional;
  - workspace and org owners can bypass it with a password if the provider has problems.
- **Their gap:** SAML setup asks for endpoints, certificates and attribute mapping, which is hard for a small company.

## monday.com (files)

- **What they do:** files can be added to an item's updates from the computer, Google Drive, Dropbox, Box, OneDrive or SharePoint.
- **Their gap:** sending copies into a folder by rule needs Zapier or a similar tool.

## ServiceM8 (files)

- **What they do:**
  - the phone app attaches files from iCloud, Box, Dropbox, OneDrive and Google Drive when emailing from a job;
  - folder automation runs through Zapier.
- **Their gap:** no built-in "save every invoice to our Drive folder".

## What we built and why

- **Drive files on jobs as live links:**
  - browse folders and search in the app;
  - plain file types (PDF, Sheet, Drawing);
  - files stay in Drive, so everyone sees the latest version.
- **Every invoice saved to the company folder:**
  - month folders;
  - a list of what was saved;
  - a plain reason and "Try again" when something fails;
  - no Zapier.
- **Company sign-in in three fields for Microsoft:**
  - tenant id, client ID and secret;
  - the redirect address to copy, and steps in plain words;
  - a test before switching it on.
- **"Only way in" without the lock-out risk:** owners keep their password. Our two-step isn't repeated when the provider asks for it. New staff from the company domain can join with a set role.

## Gaps we closed in this sprint

- **Built-in invoice copies to Drive**, which the leaders leave to Zapier.
- **A guided OpenID Connect setup** with a test, instead of SAML certificates.

## Planned, not a gap of this sprint

- **SAML 2.0** for providers without OpenID Connect.
- **SCIM**, so people are removed automatically when they leave.
- **Dropbox.**
- **Google's restricted-scope verification:** a go-live task for Google Drive browsing.
