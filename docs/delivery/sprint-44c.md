# Sprint 44C: Starter templates batch 1

- **Goal:** Five more industries set themselves up from a template: retail, hospitality, healthcare practices, education and manufacturing.
- **Status:** Done. Decision: [ADR-0126](../adr/0126-starter-templates-batch-1.md). Previews: [previews/sprint-44c](previews/sprint-44c/).

## Leader review

| Leader          | What they do                                                                | Their gap                                                                      | What we built                                                                                    |
| --------------- | --------------------------------------------------------------------------- | ------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------ |
| Odoo industries | Industry packages for retail, food and hospitality, manufacturing and more. | App bundles often set up with a partner; no South African compliance built in. | Described in a few sentences; words, forms, modules and SA compliance checks named before setup. |

Details in the [competitor review](competitor-reviews/sprint-44c-templates.md).

## Built

- **Five new packs:**

  | Pack                 | Words                 | Job forms                                           | Modules                                  | Checks                                                      |
  | -------------------- | --------------------- | --------------------------------------------------- | ---------------------------------------- | ----------------------------------------------------------- |
  | Retail               | task, customer        | store task, customer return                         | stock, purchasing, compliance            | store opening, fire, first aid                              |
  | Hospitality          | task, guest, booking  | maintenance request, function or event with a quote | bookings, stock, compliance              | fridge temperatures, kitchen closing, fire, first aid       |
  | Healthcare practices | patient, appointment  | patient follow-up, equipment service                | bookings, compliance                     | medicine cold chain, infection control, fire, first aid     |
  | Education            | task, parent, meeting | parent query (learner and grade), maintenance       | compliance, service desk                 | grounds safety, fire, first aid                             |
  | Manufacturing        | work order, customer  | production order with a quote, machine breakdown    | stock, purchasing, equipment, compliance | machine guards, forklift, OHS walk-through, fire, first aid |

- **First steps:** each pack has four, including HPCSA and SACE registrations and POPIA records where they matter.
- **The setup plan shows, before anything happens,** the compliance checks the pack adds and what it doesn't do (a list that was never shown before).
- **Checks through a contract:** Compliance is called through a new contract, so Setup never reaches into its tables. Setting up twice adds no copies.

## Verified

- **Each industry from a description:** a description picks the right pack, its plan names the checks, and applying it switches on the modules, adds exactly those checks and the job forms. Applying again adds nothing. Examples:
  - "three clothing stores in Soweto and Alex" → Retail;
  - "a restaurant and bar in Maboneng" → Hospitality;
  - "a family GP practice" → Healthcare;
  - "an ECD centre and preschool in Tembisa" → Education;
  - "a steel fabrication workshop" → Manufacturing.
- **Every built-in pack is in shape:** its checks exist in the library, and its wording preset exists.
- **Web:** the setup plan shows "Compliance checks it adds".
- **Checks:**

  | Check                                 | Result            |
  | ------------------------------------- | ----------------- |
  | API tests                             | 981 of 981 passed |
  | PHPStan level 8                       | 0 errors          |
  | Web tests (setup)                     | 6 of 6 passed     |
  | Turbo build, typecheck, lint and test | 28 of 28          |
  | Formatting                            | Passed            |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **For owners:** a few sentences give the right set-up, with everything shown and changeable first.
- **Against the leaders:** South African compliance from day one, with no partner needed.

## Sprint 44 wrap-up

- **Done when:** "Five new industries can set up from a starter template". Met and proved in tests for all five.
- **Built across 44A to 44C:**
  - compliance checks done on the phone, even offline, with failures becoming jobs, missed checks recorded and certificates renewed in time;
  - POPIA records with requests on a 30-day clock and security compromises reported through the Regulator's portal;
  - five new industry templates.
- **Decisions:** ADR-0124, ADR-0125, ADR-0126.

## Next

- **Sprint 45:** starter templates batch 2 (wholesale, security, facilities, agriculture, solar), OneDrive and Google Drive, single sign-on, a public API and webhooks, and the Peppol add-on.
