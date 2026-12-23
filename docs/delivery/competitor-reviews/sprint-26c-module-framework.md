# Competitor review: module framework (Sprint 26C)

| Product   | What they do                                                                                           | Gap for our customers                                                               |
| --------- | ------------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------------------- |
| Shopify   | Apps extend through declared extension points; merchants see what an app can access before installing. | Built for stores; per-app pricing in dollars; settings screens differ per app.      |
| WordPress | Plugins hook into anything.                                                                            | Plugins can touch everything; faults are hard to trace to plugin or core.           |
| Odoo      | Apps install per database; dependencies are worked out.                                                | Uninstalling an app deletes its data and the apps that need it.                     |
| Zoho One  | Apps switched on per organisation and per user.                                                        | Each app has its own settings and look; hard to see what an app keeps about people. |

## What we built instead

- Every module explains itself in one sentence, with what it keeps (personal information marked), what it looks at and who can do what.
- Switch optional modules on or off per company; nothing is deleted, and what it needs is switched on with it.
- One settings form for every module, drawn from what the module declares, with plain error messages.
- A frozen, checked manifest so new modules install with no change to the others.
