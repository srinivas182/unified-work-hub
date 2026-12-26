# POPIA launch review

- **Who:** the build team, as a self-review against the [POPIA requirements](popia.md), before the public launch (Sprint 51, ADR-0144).
- **This isn't legal advice.** A privacy lawyer reviews it before launch (HQ → Launch readiness → "POPIA review by a privacy lawyer").

## The eight conditions

| POPIA condition                        | Where it stands                                                                                                                                                                    | Evidence                                                                                                     |
| -------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------ |
| Accountability (s8)                    | Information officer set in HQ and shown on `/privacy`. Record of processing and PAIA manual drafted.                                                                               | [record-of-processing.md](record-of-processing.md), `/privacy`                                               |
| Processing limitation (s9 to 12)       | Imports read only the columns they need and list the rest as unused (48B). Marketing on WhatsApp only with opt-in.                                                                 | ADR-0140, Sprint 29                                                                                          |
| Purpose specification (s13, 14)        | Retention set per company; the audit log and messages follow it.                                                                                                                   | Sprint 44                                                                                                    |
| Further processing (s15)               | Customer data is never used to train AI. Prompts are minimised and redacted.                                                                                                       | ADR-0011, pen test finding 2                                                                                 |
| Information quality (s16)              | People see and correct their own profile. Owners download a person's information.                                                                                                  | Sprint 31D                                                                                                   |
| Openness (s17, 18)                     | Privacy notice in the app, on the website, the client portal and on first WhatsApp contact. Customers are told where their information is kept (a 48A safeguard).                  | `/privacy`, ADR-0139                                                                                         |
| Security safeguards (s19 to 22)        | Tenant isolation in the database, two-step sign-in, an audit log, encrypted backups, a breach notice process. Hosting safeguards confirmed per cell before real information (48A). | [threat-model.md](threat-model.md), [security-compromise.md](../operations/security-compromise.md), ADR-0139 |
| Data subject participation (s23 to 25) | Copy of a person's data; deletion decided by owners, naming what the law keeps. A client request page.                                                                             | ADR-0085, Sprint 44                                                                                          |

## Special and cross-border

- **Special personal information (s26 onwards):** the healthcare pack keeps health details behind extra permissions and an explicit purpose. Only the healthcare practices pack collects them.
- **Cross-border (s72):** a cell outside South Africa needs the written basis and the customer notice confirmed in HQ before it takes real information. The pilot's Frankfurt cell is covered that way; a South African region removes the need (ADR-0010).
- **Operators (s20, 21):** our sub-processors are listed in the record of processing. An operator agreement with each hosting provider is a 48A safeguard.

## Open before launch

1. A privacy lawyer reviews this file, the privacy notice and the customer agreement.
2. The information officer is registered with the Information Regulator, and the registration number is shown on `/privacy` (a 48A safeguard).
3. The PAIA manual is signed off and published.
