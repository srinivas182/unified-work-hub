# Support processes

Sprint 51 (ADR-0144). How we help people using Unified Work Hub, from launch.

## Ways in

| Way                   | Who uses it                    | Where it lands                                                     |
| --------------------- | ------------------------------ | ------------------------------------------------------------------ |
| WhatsApp support line | Anyone signed in (help button) | Our own workspace's inbox (number and hours in HQ → Platform keys) |
| Ideas and issues      | Anyone signed in (the guide)   | HQ → Ideas and issues; pilot customers first on HQ → Pilot         |
| Help centre           | Everyone                       | `/help-centre`: articles, searched before anyone needs to ask      |
| Security reports      | Anyone                         | `/security` → HQ → Security reports (bug bounty)                   |
| Status page           | Everyone                       | `/status`                                                          |

## Answer within

| What                                                                | First answer            | Who                   |
| ------------------------------------------------------------------- | ----------------------- | --------------------- |
| Can't sign in, or the app is down for a company                     | 1 hour in support hours | Support, then on call |
| Something broken that stops work (a job, invoice or approval stuck) | 4 working hours         | Support               |
| A question or how-to                                                | 1 working day           | Support               |
| An idea                                                             | 5 working days          | Product               |
| A security report                                                   | 1 working day           | Security (admins)     |

HQ → Pilot marks pilot feedback waiting more than a day in red. From launch, every customer's feedback has the same one-working-day first answer.

## Escalation

1. **Support** answers, finds the workspace in HQ → Customers, and checks the status page and HQ → Cells.
2. **If it's more than one customer, or a cell:** open an incident (HQ → Status page), which tells customers. Call the on-call engineer.
3. **If it's a security compromise:** follow [security-compromise.md](security-compromise.md). That covers telling owners and the Regulator under POPIA s22.
4. **If data must be restored:** follow [disaster-recovery.md](disaster-recovery.md). A single workspace can be restored on its own.

## What support can and can't do

- Support can see customers, cells, feedback and the HQ audit log; pause a workspace; and switch features.
- **Support can't see a customer's business data.** To look inside a workspace, the owner invites support as a guest for the time needed. We never ask for passwords.
- Every HQ action is in the HQ audit log.

## Each week

- **Check-ins:** pilot customers, recorded in HQ → Pilot.
- **Review:** late answers, the top five issues, and the help centre articles people searched for and didn't find.
