# Sprint 43C: Expense claims with receipts and approvals

- **Goal:** Staff claim what they paid for work, from a photo of the slip, and get it approved and paid back.
- **Status:** Done. Decision: [ADR-0123](../adr/0123-expense-claims.md). Previews: [previews/sprint-43c](previews/sprint-43c/).

## Leader review

| Leader       | What they do                                                | Their gap                                                                      | What we built                                                                            |
| ------------ | ----------------------------------------------------------- | ------------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------- |
| Expensify    | SmartScan, mileage, approvals, reimbursement; from $5/user. | Headline price needs their card; per active user; scanning can be slow.        | Slip reading included; SA VAT rules; manager approves with the slip; posts to the books. |
| Zoho Expense | AI Autoscan, GPS mileage, approvals; free for 3 users.      | 20 scans a user a month on Free and Standard; multi-level approvals cost more. | No scan limits beyond fair use; approval rules included; books built in.                 |

Details in the [competitor review](competitor-reviews/sprint-43c-expenses.md).

## Built

- **The Expenses module,** off until an owner switches it on.
- **Claiming** (web and phone):
  - take a photo of the slip, and where, when, total, VAT and category fill themselves in for you to check;
  - no slip? Say why;
  - VAT worked out at 15%; fuel and meals carry none, with the reason shown;
  - kilometres in your own car at the company's rate (SARS's R4.95 by default), worked out as you type;
  - the job it was for;
  - "Already claimed?" when the same amount on the same day comes in twice.
- **Approval:** the person's manager first, then the group's approval rules. The approver opens the claim with the slip from Approvals. The person is told when it's approved or turned down, and why.
- **My claims:** waiting, to be paid back, paid this month, and every claim with where it stands. A claim still waiting can be taken back.
- **Team (finance):**
  - to pay back, waiting, and paid this month;
  - choose all, then "Mark paid" with a date and reference, showing the total per person.
- **Settings:** rate per kilometre with SARS's rate beside it, and the amount above which a slip is needed.
- **The books:** an approved claim posts the cost to its category's account, claimable VAT to VAT paid, and the total to "Expense claims owed to staff". Paying back clears it from the bank.

## Verified

- **Claimed and approved (the Sprint 43 done-when for expenses):** Thabo photographs a Builders Warehouse slip. It's read as R 1 149.99 with R 150 VAT, materials, 22 December. He sends it for job "Network cabling for Orlando Clinic".
  - Lerato, his manager, is asked first and opens the slip.
  - She approves, and Thabo hears "Approved: Materials and tools at Builders Warehouse Rivonia on 22 Dec, R 1 149.99".
- **The books:**
  - the slip posts Materials R 1 000, VAT paid R 150, and Owed to staff R 1 150;
  - fuel of R 650 posts with no VAT;
  - finance marks both paid, Bank pays out, and paying the same claim again is refused.
- **Rules:**
  - 42.5 km at R4.95 is R 210.38, and kilometres need a description;
  - a claim with no slip and no reason is refused, and so are future dates and too much VAT;
  - the same claim twice asks first;
  - only the owner changes the rate, and a higher slip limit lets small claims through.
- **Declined and private:** a turned-down lunch shows "Team lunches come from the welfare budget". A waiting claim can be taken back. A colleague can't see the claim, finance can, and another workspace can't.
- **Web and phone:**
  - the slip fills the claim and the duplicate question sends the confirmation;
  - fuel shows why there's no VAT, and kilometres are worked out;
  - a declined claim shows why, with the slip;
  - phone sums are right.
- **Checks:**

  | Check                                 | Result            |
  | ------------------------------------- | ----------------- |
  | API tests                             | 966 of 966 passed |
  | PHPStan level 8                       | 0 errors          |
  | Web tests (expenses)                  | 4 of 4 passed     |
  | Turbo build, typecheck, lint and test | 28 of 28          |
  | Formatting                            | Passed            |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **For staff:** a photo and a check, on the phone or the web, with the reason if it's turned down.
- **Against the leaders:** reading included without scan caps, South African VAT and SARS rates built in, the right approver with the slip in view, and the books done for you.

## Sprint 43 wrap-up

- **Done when:** "A client books online; a contract renewal alert fires; an expense is claimed and approved." All three met and proved in tests.
- **Built across 43A to 43C:**
  - online bookings with a phone-first booking page and reminders;
  - a contracts register with renewal jobs at the lead time the owner chooses;
  - expense claims from a photo of the slip, approved and posted to the books.
- **Decisions:** ADR-0121, ADR-0122, ADR-0123.

## Next

- **Sprint 44:** compliance and the first five industry templates.
