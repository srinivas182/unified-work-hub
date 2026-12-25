# Competitor review: payroll from elsewhere (Sprint 38D)

Checked 25 December 2026.

| Leader                      | What they do                                                                                           | Their gap                                                 | What we do                                                                                   |
| --------------------------- | ------------------------------------------------------------------------------------------------------ | --------------------------------------------------------- | -------------------------------------------------------------------------------------------- |
| SimplePay and Xero          | SimplePay posts pay runs to Xero; its API gives each pay run's accounting lines.                       | For Xero users only; our customers keep their books here. | SimplePay pay runs come into our books, with each line's account chosen once and remembered. |
| Syft, Puzzle (Gusto)        | Bring payroll data from SimplePay (Syft) or Gusto (Puzzle) into reporting or books as journal entries. | A separate tool, or not in South Africa.                  | Built into the books, plus a file route for any payroll.                                     |
| Sage Payroll, PaySpace, VIP | Export a pay run's journal or general ledger as a file.                                                | Retyped into accounting by hand.                          | The file is read, checked for balance and posted once.                                       |

## Gaps we closed

- **Side and label:** each line is mapped by its side and label, so the company's UIF and SDL land as a cost and as owed to SARS.
- **Mistakes:** a wrong import can be reversed and brought in again.

## Still behind

- A first live SimplePay run, with a real key provided as a secret.
- No public Sage Payroll API for South Africa, so Sage comes in by file.

## Sources

- SimplePay API docs (payment runs, accounting lines, bulk input); "Add API Users".
- Syft help: SimplePay import. Puzzle: Gusto payroll automation guide.
- Sage developer: Business Cloud Payroll API (the German product).
