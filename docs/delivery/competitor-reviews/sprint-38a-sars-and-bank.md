# Competitor review: EMP201 and bank payments (Sprint 38A)

Checked 25 December 2026.

| Leader                    | What they do                                                                                                                                     | Their gap                                  | What we do                                                                                                                           |
| ------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------ |
| SimplePay                 | One EFT file with every salary payment, for uploading to the bank. It doesn't pay staff or connect to the bank directly. Creates EMP201 figures. | Its own system, with the books elsewhere.  | A bank file and the EMP201 straight from the final run. SARS's payment is matched in our own books against "PAYE, UIF and SDL owed". |
| SARS eFiling and e@syFile | Where the EMP201 is declared. SARS adds the 19-digit payment reference, which links the payment to the declaration.                              | You type the figures in yourself.          | Each figure ready to copy, the due date, and the payment reference kept with the month. A later change to the month is flagged.      |
| Spreadsheets              | Totals added by hand.                                                                                                                            | Easy to miss a weekly run or a correction. | Every final run paid in the month is added up automatically.                                                                         |

## Gaps we closed

- **"Changed since submitting":** a run finalised after the EMP201 went in shows the difference.
- **Who isn't in the bank file:** people with no bank account are named so they can be paid another way.
- **Due date:** shown on the run and the SARS tab, moved to the working day before.

## Still behind

- **Bank-specific file layouts.** SimplePay has them; we give one CSV most business banking accepts. Planned with the specialist in Sprint 39.
- **ETI.** Not supported yet.

## Sources

- SARS: "EMP 201 Completion", "Completing the monthly employer declaration (EMP201)".
- SimplePay help: "EFT Settings", "Pay Runs".
