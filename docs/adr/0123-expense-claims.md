# ADR-0123: Expense claims with receipts and approvals

- **Status:** Accepted
- **Date:** 2026-12-25
- **Sprint:** 43C

## Context

Sprint 43's third module is expense claims: staff pay for something for work (or drive their own car) and are paid back. Leaders (Expensify, Zoho Expense) charge per active user, limit receipt scans on cheaper plans, and sync to accounting systems through integrations. Here the approval rules, the person's manager (Staff), jobs and the books already exist.

## Decision

1. **A new optional module, Expenses** (`app/Modules/Expenses`, off by default).
   - **Tables:** `expense_claims` and `expense_settings` (one per company), both with RLS.
   - **Permissions:** `expenses.claim.create` (claim your own), `expenses.claim.view_all`, `expenses.claim.pay` and `expenses.settings.manage`.
2. **The slip.** `POST /expenses/receipts` keeps the photo in the person's own folder (`group/company/expenses/user/`). When AI reading is on, the photo is read through `DocumentReader` and suggestions come back for where, when, the total, the VAT and a category.
   - **Who decides:** the person checks the suggestions before sending (ADR-0011).
   - **What's sent:** only the photo. Card numbers, names and ID numbers are told to be left out.
   - **When reading fails:** it never blocks a claim.
   - **Claiming:** the claim names the kept photo by its token, which only resolves inside the claimant's own folder.
3. **What a claim holds:** a date (not in the future), where, a category, the amount with VAT, the VAT that can be claimed back, a note and an optional job.
   - **VAT by category.** Fuel is zero-rated, and VAT on meals and entertainment is denied (VAT Act s17(2)(a)). Claims in those categories carry no VAT.
   - **VAT checks:** VAT can't be more than 15/115 of the amount.
   - **Kilometres:** distance and where you drove, at the company's rate. The default is SARS's R4.95 from 1 March 2026. The settings say that paying more makes the extra taxable.
   - **No slip:** a slip, or a reason there isn't one, is needed above the company's limit (R0 by default, so every claim).
   - **The same claim twice:** same person, same date and same amount returns 409 "Already claimed?". The person can confirm.
4. **Approval** goes through `ApprovalRequests::askFor` (subject `expense`).
   - **Who:** the person's manager from `StaffDirectory` answers first when the company has no expense rule. After that, it follows the group's rules.
   - **The contract gains two methods:** `isApprover` (so an approver can open the claim and its slip) and `lastComment` (why it was turned down).
   - **On `ApprovalDecided`:** the claim is approved or declined, the person is told, and an approved claim publishes `ExpenseApproved`.
   - **Taking it back:** the claimant can take back a claim that's still waiting, which withdraws the request.
5. **The books.** Accounting listens to two events from Expenses.
   - **`ExpenseApproved`:** the cost goes to the category's account (a mapping, else the chart's usual code, else cost of sales). Claimable VAT goes to VAT paid, and the total to a new system account, 2370 "Expense claims owed to staff", made the first time it's needed. The event carries the account code, so Accounting doesn't depend on Expenses' classes.
   - **`ExpensePaid`:** Dr 2370, Cr Bank.
6. **Paying back.** Finance marks approved claims paid, one at a time or chosen together, with a date and a reference. Each person is told.
7. **Audit:** `expenses.claim.submitted`, `.withdrawn`, `.paid` and `expenses.settings.changed`.

## Consequences

- A claim is a photo and a check on the phone or the web. The approver sees the slip, and the books are right without anyone typing a journal.
- Paying through a bank batch file, adding claims to the next pay run, and charging job claims on to the client's invoice are planned. They'll use the same events.
