# Competitor review: matching bank lines (Sprint 33B)

| Product           | What they do                                                                               | Gap we close                                                                                                                                                         |
| ----------------- | ------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Xero (with JAX)   | Suggests matches mainly on equal amounts; bank rules; AI reconciles when highly confident. | Users report wrong invoice matches and ask for invoice-number matching and per-rule auto. We match on the number, and rules switch "by itself" on or off one by one. |
| Sage Accounting   | Bank rules applied to incoming transactions; entries to create are suggested.              | We also suggest client and supplier invoices and transfers between your own accounts, and save a rule while you match.                                               |
| QuickBooks Online | Bank rules and matching to open invoices and bills.                                        | Each line shows its best match in plain words ("Sure: Payment for EKA-INV-0042 · Acme"); "Match the 6 sure ones" in one press.                                       |

Sources: Xero (bank reconciliation pages; JAX's Rule, Match, Memory and Prediction methods; product ideas on invoice-number matching and rules-only or per-rule auto-reconcile); Sage help on bank rules.
