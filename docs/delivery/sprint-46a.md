# Sprint 46A: Partner portal and referral tracking

- **Goal:** A partner onboards a customer and is credited.
- **Status:** Done.
  - Decision: [ADR-0131](../adr/0131-partner-programme.md).
  - Previews: [previews/sprint-46a](previews/sprint-46a/).

## Leader review

| Leader     | What they do                                                                                     | Their gap                                                                | What we built                                                                                                |
| ---------- | ------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------ |
| monday.com | Partner commission tiers (10%, then 15%, then 20%) through PartnerStack, US$300 minimum payout   | Separate platform; tiers and dollar thresholds to work out               | One portal in rand: owed, earned, each customer's stage and a statement; credited the moment a customer pays |
| Xero       | Refer-a-friend 30% monthly for up to 12 months through PartnerStack; Partner Hub for accountants | Referral tracking outside the product; partner side for accountants only | Invitations with a note and their own code; tracking from link to payment, built in, for IT resellers        |

Details in the [competitor review](competitor-reviews/sprint-46a-partners.md).

## Built

- **Partner portal** (partners.<platform domain>):
  - sign-in with an emailed link;
  - the partner's link and code;
  - "Invite a customer" with a note;
  - owed, earned, number of customers and number paying;
  - each customer from invited to paying, with what the partner earned and until when;
  - a statement.
- **Referral tracking:**
  - `?ref=` on sign-up (email and Google) is kept on the new workspace;
  - it goes to the control plane with the first sync, first touch only;
  - each invitation has its own code.
- **Credit:** a share of each paid invoice before VAT (20% for 12 months by default), added when the payment settles, once per invoice, and emailed.
- **HQ → Partners:** add, change, pause, see customers and the statement, record payouts.
- **Edge:** sends `hq.` and `partners.` API calls to the control plane. `hq` and `partners` are reserved as workspace names.

## Verified

- **The done-when, end to end:**
  1. HQ adds Ekasi.
  2. Sipho signs in with the emailed link.
  3. He invites Mzansi Plumbing, which gets a sign-up link with the invitation's code.
  4. The workspace appears with that code and shows as "On free trial".
  5. It pays, and Ekasi is credited 20% before VAT and emailed. The portal shows "Paying, earning until" a year on.
  6. HQ records the payout and the balance goes to zero; a payout above the balance is refused.
- **Rules:**
  - the general link works too;
  - an invoice never earns twice;
  - nothing after the commission months, or while paused;
  - an unknown code, or a later sync, doesn't attach a customer;
  - the same address can't be invited twice.
- **Sign-in:**
  - an unknown address gets the same answer and no email;
  - a used or bad link is refused;
  - partners can't reach HQ;
  - support staff can view but not add.
- **Cell:** a sign-up with `ref` keeps the upper-cased code on the group and sends it to the control plane; a malformed code is refused.
- **Checks:**

  | Check                                 | Result              |
  | ------------------------------------- | ------------------- |
  | API tests                             | 1017 of 1017 passed |
  | PHPStan level 8                       | 0 errors            |
  | Turbo build, typecheck, lint and test | 28 of 28            |
  | Formatting                            | Passed              |

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

- **For partners:** one link, one form to invite, and a page that answers "what am I owed, and from whom?"
- **For HQ:** one form to add a partner, and payouts against a balance that can't go negative.

## Planned, not in this sprint

- **Partner tiers.**
- **Partner help access** to a customer's workspace, with the customer's approval.
- **Paystack payouts.**

## Still to come in Sprint 46

- **46B:** rewards v2 (badges, and credit by name in the changelog) and the security bug bounty.
