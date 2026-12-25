# Sprint 45A: Starter templates batch 2

- **Goal:** Five more industries: wholesale, security, facilities, agriculture and solar.
- **Status:** Done. Decision: [ADR-0127](../adr/0127-starter-templates-batch-2.md). Previews: [previews/sprint-45a](previews/sprint-45a/).

## Leader review

| Leader          | What they do                            | Their gap                                                              | What we built                                                                 |
| --------------- | --------------------------------------- | ---------------------------------------------------------------------- | ----------------------------------------------------------------------------- |
| Odoo industries | Industry packages built from Odoo apps. | No PSIRA, CoC or chemical-safety records; often set up with a partner. | Each pack switches on what it needs and adds SA checks and certificate kinds. |

Details in the [competitor review](competitor-reviews/sprint-45a-templates.md).

## Built

| Pack                       | Words                         | Job forms                                                   | Modules                                        | Checks and certificates                                                                        |
| -------------------------- | ----------------------------- | ----------------------------------------------------------- | ---------------------------------------------- | ---------------------------------------------------------------------------------------------- |
| Wholesale and distribution | order, customer               | customer order with a quote, return or credit               | stock, purchasing, deliveries, compliance      | warehouse safety, forklift, fire, first aid                                                    |
| Security services          | incident, site visit          | incident with the SAPS case number, installation or repair  | field visits, compliance                       | guard patrol, first aid, fire; PSIRA registrations                                             |
| Facilities and cleaning    | work order, site visit        | work order by trade, client complaint                       | field visits, equipment, contracts, compliance | cleaning round, chemical store, fire, first aid                                                |
| Farming and agriculture    | task, buyer                   | farm task by block, sale to a buyer                         | stock, equipment, compliance                   | chemical store, forklift, first aid, fire                                                      |
| Solar and electrical       | install, customer, site visit | solar install with kW, kWh, quote and CoC, service or fault | field visits, stock, equipment, compliance     | heights and electrical before each install, first aid, fire; wireman's licence or PV GreenCard |

- **Five new ready-made checks and two certificate kinds** were added to Compliance.

## Verified

- **Each industry from a description:** each picks its pack, names its checks, switches on its modules and adds its checks and job forms, with no copies on a second run. Examples:
  - "a wholesale distributor with a warehouse in Germiston" → Wholesale;
  - "armed response and guarding company" → Security;
  - "cleaning and facilities management for office parks" → Facilities;
  - "a citrus farm near Letsitele" → Agriculture;
  - "we install solar panels, inverters and batteries" → Solar.
- **All 16 industries plus a general start** are available and in shape (the done-when asks for 15).
- **Checks:**

  | Check                                 | Result            |
  | ------------------------------------- | ----------------- |
  | API tests                             | 986 of 986 passed |
  | PHPStan level 8                       | 0 errors          |
  | Turbo build, typecheck, lint and test | 28 of 28          |
  | Formatting                            | Passed            |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **For owners:** a security firm, solar installer or farm gets its own words, forms and safety records in one step.

## Still to come in Sprint 45

- **45B:** a public API with keys, and webhooks, with documentation.
- **45C:** OneDrive and Google Drive, and single sign-on.
- **45D:** the SARS e-invoicing (Peppol) add-on, if SARS's rules are final.
