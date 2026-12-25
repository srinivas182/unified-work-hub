# ADR-0129: OneDrive and Google Drive; company sign-in (single sign-on)

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 45C
- **Builds on:**
  - ADR-0023 (OAuth relay);
  - ADR-0039 (Google and Microsoft personal sign-in);
  - ADR-0122 and the calendar connections (each person's own delegated access).

## Context

Sprint 45 lists "OneDrive and Google Drive; single sign-on".

- **Drive files:** SA businesses keep plans, quotes and photos in OneDrive or Google Drive and don't want them copied into another system.
- **Invoice copies:** accountants want a copy of every invoice in the company folder.
- **Sign-in:** larger customers want staff to sign in with their work account, so that turning off that account closes access everywhere.

## Decision

### Drives (new module `drives`, off until switched on)

1. **Each person connects their own Drive,** like calendars. The connection is only usable by its owner (an `own_only` row-level policy). It uses the platform's Microsoft and Google apps from HQ, through the shared OAuth relay. One Drive per person.
2. **Scopes:**
   - **OneDrive:** delegated `Files.ReadWrite.All`, covering the person's OneDrive and SharePoint files they can open.
   - **Google:** `drive.readonly` to browse and attach, and `drive.file` to save copies.
   - `drive.readonly` is a Google _restricted_ scope. Google's verification and security assessment is a go-live task (Sprints 49–50). Until then, Google Drive works for test users only.
3. **Attach to jobs as links:**
   - the person browses folders or searches in the app and ticks files;
   - each file is checked in Drive first;
   - we keep name, type, size and address, never the contents.
   - Anyone who can see the job sees the links; opening one uses their own Drive access.
   - The person who attached a file, or an owner, can remove it.
4. **Invoice copies:**
   - an owner, admin or finance person picks a folder in their own Drive;
   - every issued invoice and credit note is saved there as the client's PDF (Billing's new `SalesDocuments::issuedPdf` contract), in a month folder;
   - a queue job retries for about a day;
   - if Drive refuses access, the copy fails with a plain reason, the connection is marked "connect again", and the list offers "Try again".

### Company sign-in (Identity)

5. **OpenID Connect with the company's own provider:**
   - presets for Microsoft Entra ID (a tenant id; `common` is refused) and Google Workspace (`hd` checked);
   - "other" for Okta, Auth0, JumpCloud or Keycloak by issuer address.
   - Discovery is fetched over https from a public address and cached for an hour.
6. **The provider's app sends people to the workspace's own address** (`/api/v1/auth/sso/callback`), shown with a copy button.
7. **The ID token comes straight from the token endpoint over TLS** (OpenID Connect allows TLS in place of a signature check here). We check:
   - audience, nonce, expiry and issuer (against discovery);
   - that the email is in the company's domains;
   - for Google, that the email is verified and the hosted domain matches.
8. **Choices for the owner:**
   - **on;**
   - **only way in** for those domains: password, personal Google or Microsoft sign-in, and passkeys are refused after the password is checked, so nothing is revealed. Owners can always use their password, so a broken provider never locks everyone out (Slack does the same);
   - **trust the provider's two-step:** the handoff counts as two-step done;
   - **new people from the domains join** one company with a chosen company role.
   - The owner tests the setup before switching it on.
9. **Answers never reveal whether an account exists.** The email check depends only on the domain.

## Consequences

- **Leaving the company closes access:** turning off a person's work account stops their sign-in here.
- **Files stay in the customer's Drive:** no duplicate storage, and POPIA scope stays small.
- **Planned (not this sprint):**
  - SAML 2.0 for providers without OpenID Connect;
  - SCIM, to remove people automatically when they leave;
  - Dropbox;
  - attaching Drive files to clients.
