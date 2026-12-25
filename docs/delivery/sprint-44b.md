# Sprint 44B: POPIA records

- **Goal:** Every company keeps its POPIA duties on one page: the Information Officer, the register, requests and security compromises.
- **Status:** Done. Decision: [ADR-0125](../adr/0125-popia-records.md). Previews: [previews/sprint-44b](previews/sprint-44b/).

## Leader review

| Leader        | What they do                                                                | Their gap                                 | What we built                                                                            |
| ------------- | --------------------------------------------------------------------------- | ----------------------------------------- | ---------------------------------------------------------------------------------------- |
| OneTrust      | POPIA request forms and workflows, consent, data mapping, breach templates. | Enterprise platform sold by demo.         | Included; one page with what's still to do; requests and compromises become jobs.        |
| GDPR Register | A POPIA register of processing beside GDPR, transfers, risk.                | GDPR-first; another tool beside the work. | Register filled from suggestions based on the modules in use, with special info flagged. |

Details in the [competitor review](competitor-reviews/sprint-44b-popia.md).

## Built

- **POPIA tab in Compliance,** for owners, admins and the Information Officer.
- **What's still to do,** in plain words, with the Information Officer, their registration and a link to the Regulator's eServices portal.
- **The register of how we use personal information:**
  - suggestions from the modules in use, added in a tap;
  - whose information, what kinds, why we may (in plain words) and how long it's kept;
  - special information flagged.
- **Requests from people:**
  - log who asked for what and when, and a job goes to the Information Officer;
  - "Answer by" with days left, and reminders a week before and on the day;
  - extend once by 30 days with a reason, before the time runs out;
  - close as done or refused with the outcome.
- **Security compromises:**
  - recording one makes an urgent job linking the Regulator's portal, and the officer and owners are told;
  - two steps: reported (with the portal's reference) and people told (how), and the job closes when both are done.

## Verified

- **What's still to do:** starts with "Name your Information Officer". After naming and registering them, publishing the PAIA manual and adding staff records from the suggestions, nothing is left. Staff records are flagged as holding special information, and a made-up reason is refused.
- **A request:**
  - Thandi's access request received 5 February is due 7 March;
  - the Information Officer gets "Answer by 7 Mar: See what we hold request from Thandi Mokoena" and is reminded on 28 February;
  - extending moves it to 6 April, and a second extension is refused;
  - closing it closes the job.
- **A security compromise:** a stolen laptop makes an urgent job with the portal link. "Reported" without the portal's reference is refused. With both steps recorded, the job closes.
- **Access:** staff can't see POPIA records, and another workspace can't touch them.
- **Web:** the tab shows what's still to do and the suggestions, and walks a compromise through reporting with the portal link.
- **Checks:**

  | Check                                 | Result            |
  | ------------------------------------- | ----------------- |
  | API tests                             | 975 of 975 passed |
  | PHPStan level 8                       | 0 errors          |
  | Web tests (compliance)                | 3 of 3 passed     |
  | Turbo build, typecheck, lint and test | 28 of 28          |
  | Formatting                            | Passed            |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **For owners:** one page says what POPIA still needs, and the duties with deadlines become jobs.
- **Against the leaders:** what OneTrust sells to enterprises, sized for a South African small business and included.

## Still to come in Sprint 44

- **44C:** starter templates for retail, hospitality, healthcare practices, education and manufacturing.
