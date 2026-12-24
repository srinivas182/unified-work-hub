# Competitor review: bank accounts and statement import (Sprint 33A)

| Product              | What they do                                                                                                    | Gap we close                                                                                                               |
| -------------------- | --------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------- |
| Sage Accounting (SA) | Direct bank feeds with FNB, Nedbank, Standard Bank and others; statement import as well.                        | Feeds depend on bank agreements and Sage's package. We import every SA bank's OFX and CSV today; feeds follow in 33C.      |
| Xero                 | Statement import (OFX, QIF, CSV with a fixed header layout); a duplicate statement lines report.                | Duplicates aren't removed by themselves there. We skip lines already here before saving, even from overlapping statements. |
| Banks' own downloads | Every bank lets you download transactions, but CSV layouts differ (debit/credit columns, fees, preamble lines). | We read the common layouts as they come, show unreadable rows by number, and let a person pick columns when we can't tell. |

Sources: Sage South Africa (supported banks, connect my bank, FNB and Sage direct feeds); Standard Bank (bank feeds); Nedbank (Sage direct feed); Xero product ideas (duplicate statement lines, OFX v2) and help on importing statements.
