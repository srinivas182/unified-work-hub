# Module manifest v1

Every module has `app/Modules/{Module}/module.json`. The format is frozen at version 1 ([ADR-0065](../adr/0065-module-manifest-v1-and-company-modules.md)); the platform refuses a manifest it can't read.

| Field                  | Required | What it is                                                                                            |
| ---------------------- | -------- | ----------------------------------------------------------------------------------------------------- |
| `manifest`             | no (1)   | Always `1`.                                                                                           |
| `key`                  | yes      | Lowercase kebab-case, unique.                                                                         |
| `name`, `version`      | yes      | Shown to owners and HQ.                                                                               |
| `summary`              | yes      | One sentence an owner understands (160 characters at most; no "SLA", no ADR numbers).                 |
| `description`          | no       | Longer text for developers.                                                                           |
| `icon`                 | yes      | A Lucide icon name, e.g. `palmtree`.                                                                  |
| `core`                 | no       | `true`: always on. `false`: an owner can switch it off per company; data is kept.                     |
| `roles`                | no       | Deployments that load it: `cell`, `control-plane` (ADR-0015).                                         |
| `providers`            | no       | Service providers.                                                                                    |
| `permissions`          | no       | `module.resource.action`, each with a label in `permission_details`.                                  |
| `role_defaults`        | no       | Permissions each system role gets.                                                                    |
| `audit_events`         | no       | Audit actions with plain labels.                                                                      |
| `publishes`/`consumes` | no       | Domain event classes.                                                                                 |
| `actions`              | no       | What a person or My Buddy can ask the module to do (route name, permission).                          |
| `depends_on`           | no       | Module keys it needs. A core module can't depend on an optional one; no cycles.                       |
| `stores`               | yes      | `[{ "what": "…", "personal": true }]`: what it keeps, for owners and POPIA. An empty list if nothing. |
| `uses`                 | no       | What it reads from other modules, in plain words.                                                     |
| `settings`             | no       | Company settings; Settings → Modules draws the form from them.                                        |

## Settings

```json
{
  "key": "whos_away",
  "label": "Who sees who's away",
  "type": "choice",
  "default": "everyone",
  "help": "Colleagues only see that someone is away, never which kind of leave.",
  "options": [
    { "value": "everyone", "label": "Everyone in the company" },
    { "value": "managers", "label": "Only managers" }
  ]
}
```

Types: `boolean`, `number` (`min`, `max`), `text` (`max` characters, default 500), `choice` (`options`). A default must fit its type. Read values with `ModuleSwitches::settings($key, $companyId)`; you always get every key, with defaults filled in.

## Switching off

Optional modules get `EnsureModuleOn` on every API route automatically. Listeners that act on their own (an inbound message, a schedule) should check `ModuleSwitches::isOn($key, $companyId)` first.
