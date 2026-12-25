# Competitor review: Sprint 43C, expense claims

Researched on 25 December 2026, from the leaders' own pricing pages and review sites.

## Expensify

- **What they do:**
  - SmartScan receipt capture, mileage, multi-level approvals and reimbursement;
  - Collect from $5 a user a month, Control from $9.
- **Their gap:**
  - the headline prices assume most spend goes through the Expensify Card;
  - charged per active user, which is hard to forecast;
  - reviewers mention slow or unreliable scanning at times.

## Zoho Expense

- **What they do:**
  - AI receipt Autoscan, mileage by GPS, approvals, and South African pricing pages;
  - the free plan covers three users, and paid plans start at about $3 to $5 a user.
- **Their gap:**
  - 20 Autoscans a user a month on Free and the entry plan;
  - multi-level approvals only on higher plans;
  - the books live in another product.

## What we built and why

- **Claim from a photo:** photograph the slip and the claim fills itself in (where, when, total, VAT, category). You check it and send it. There's no scan limit beyond a fair-use rate limit.
- **South African VAT rules built in:**
  - no VAT to claim on fuel (zero-rated) or on meals and entertainment;
  - VAT capped at 15/115 of the amount;
  - kilometres at SARS's R4.95, with a warning if the company pays more.
- **The right approver:** the person's manager first, then the group's approval rules. The approver opens the claim and sees the slip.
- **Straight to the books:** approved claims post the cost, the VAT and what's owed to the person. Paying back clears it from the bank.
- **Pay back in one go:** finance chooses all approved claims, marks them paid with a reference, and everyone is told.
- **Fewer mistakes:**
  - the same claim twice is caught;
  - a slip, or a reason there isn't one, is asked for;
  - future dates are refused.
- **On the phone too:** camera, categories as big buttons, kilometres worked out as you type.

## Gaps we closed in this sprint

- **Why it was turned down:** approvals didn't pass the comment back, so the person only saw "Not approved". The contract now gives the last comment, and the claim and the email show it.
- **Approvers couldn't open the claim:** only the claimant and finance could. Approvers now can, slip included.

## Planned, not a gap of this sprint

- **A bank batch file** to pay everyone at once (each bank's format).
- **Claims in the pay run:** adding approved claims to the next pay run instead.
- **Billing claims on:** claims for a job charged on to the client's invoice.
- **Offline claims on the phone:** queue a claim with no signal (the outbox exists; receipts need upload on reconnect).
