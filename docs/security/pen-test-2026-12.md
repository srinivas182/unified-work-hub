# Internal penetration test, December 2026 (Sprint 31A)

- **Who:** the build team, from inside the codebase (white-box). This isn't the independent test the plan asks for; that one is still to be booked with an outside firm before launch, and this report is its starting brief.
- **Scope:** the cell API (`/api/v1`), the control plane and HQ API, the public website endpoints, database isolation, and the production configuration in `infra/`.
- **Method:** automated sweeps that run in CI from now on, plus a manual review of the risky areas.

## What was tested

| Area                                                            | How                                                                                                                                                                              | Result                                                                                                                                                                                                                                                                                                                                  |
| --------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| One customer reading another's records                          | Customer A gets the full acceptance workspace. Customer B's owner calls every signed-in endpoint (over 300 calls, every method) with A's real record ids in each path parameter. | No answer contained any of A's ids, and none of A's rows changed. A control run as A's owner shows the check does catch A's ids.                                                                                                                                                                                                        |
| One company reading another company's records in the same group | Someone who works only in Julocode calls every signed-in GET endpoint with Ekasi's record ids from the 112 company-scoped tables.                                                | No Ekasi ids came back. A control run as the group owner sees them.                                                                                                                                                                                                                                                                     |
| Database isolation                                              | Catalogue check over every table with `group_id`.                                                                                                                                | 141 tables have row-level security and a `tenant_isolation` policy. Every one is forced, apart from 3 used by owner-run functions that have a fixed search path. The 32 tables with a group but no row-level security hold only pointers: control-plane rows, hashed tokens and scheduler ids. They're listed with reasons in the test. |
| Endpoints anyone can call                                       | Every unauthenticated route is matched against a reviewed list. Every public route that takes input must be rate-limited.                                                        | 110 public routes, each a token link, a signed URL, a verified webhook, the shared website, or sign-in, which is limited in the services. Every one that takes input is limited.                                                                                                                                                        |
| HQ roles                                                        | Every HQ action must check the staff role.                                                                                                                                       | All 38 do.                                                                                                                                                                                                                                                                                                                              |
| Injection                                                       | Search for raw SQL built from variables.                                                                                                                                         | None. RLS identifiers are validated before use.                                                                                                                                                                                                                                                                                         |
| Cross-site scripting                                            | Search for raw HTML in the web app. Review how files are served.                                                                                                                 | No raw HTML. Downloads go out as `application/octet-stream` with `nosniff`. The API sends `default-src 'none'`.                                                                                                                                                                                                                         |
| Redirects after OAuth                                           | Review the relay endpoints.                                                                                                                                                      | They return only to our own subdomains.                                                                                                                                                                                                                                                                                                 |
| SECURITY DEFINER functions                                      | Catalogue check.                                                                                                                                                                 | All have a fixed `search_path`.                                                                                                                                                                                                                                                                                                         |

## Findings and fixes

| #   | Finding                                                                                                                                                                      | Severity               | Fixed by                                                                                                                       |
| --- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------- | ------------------------------------------------------------------------------------------------------------------------------ |
| 1   | The production config didn't set the session cookie's `Secure` flag, so a session could travel over plain HTTP if a request was ever downgraded.                             | Medium                 | `session.secure` is now on by default in production, and the Kubernetes config sets it explicitly. A test keeps both in place. |
| 2   | The website bot sent earlier "bot" turns to the AI provider without redaction. The browser supplies those turns, so a visitor could slip contact details past the redaction. | Low                    | Every turn is redacted. Tested.                                                                                                |
| 3   | Four public upload endpoints checked file types only in the service, not at the request.                                                                                     | Low (defence in depth) | Type rules added at the request (`mimes:`). An SVG posing as a photo is refused. Tested.                                       |

Nothing at high or critical.

## Guards that stay

Four tests now run on every pull request, so these don't come back:

- `tests/Feature/Security/CrossTenantSweepTest.php` checks between customers and between companies.
- `tests/Feature/Security/RlsCatalogTest.php` checks every table with a group.
- `tests/Feature/Security/RouteGuardsTest.php` checks public routes and the secure cookie.
- `tests/ControlPlane/HqRouteGuardsTest.php` checks HQ roles.

## For the independent test

These are worth an outside eye:

- Business-logic abuse in billing and credits: top-ups, rewards and proration.
- The supplier API keys.
- Signed-URL lifetimes on mobile.
- The WhatsApp and Paystack webhooks under replay.
- Rate limits under distributed traffic, at the edge (Cloudflare).
- The mobile app's token storage.
