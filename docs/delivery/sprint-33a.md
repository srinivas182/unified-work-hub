# Sprint 33A: Bank accounts and statement import

- **Goal:** Get every bank transaction in, once, from any South African bank.
- **Status:** Done. Decision: [ADR-0090](../adr/0090-bank-accounts-and-statement-import.md). Previews: [previews/sprint-33a](previews/sprint-33a/).

## Leader review

| Leader               | What they do                                                                                                 | Their gap                                                                                   | What we built                                                                                                                |
| -------------------- | ------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- |
| Sage Accounting (SA) | Direct bank feeds with the big banks; statement import too.                                                  | Feeds hang on bank agreements; Standard Bank's feed can only be set up from a Sage package. | Import that works with every bank today (OFX and each bank's CSV); feeds come in 33C as an integration.                      |
| Xero                 | Statement import; a duplicate statement lines report.                                                        | Duplicates aren't removed by themselves; overlapping imports cause trouble.                 | A preview that marks "Already here" before anything is saved; the same or an overlapping statement adds nothing.             |
| Banks' downloads     | CSV layouts differ: debit and credit columns, Capitec's fee column, lines before the header, comma decimals. | Most tools need the file reshaped first.                                                    | We read those layouts as they come, list unreadable rows by number, and ask which columns are which only when we can't tell. |

Sources: Sage South Africa (supported banks; FNB and Sage direct feeds); Standard Bank and Nedbank bank-feed pages; Xero product ideas on duplicate statement lines and OFX v2. Details in the [competitor review](competitor-reviews/sprint-33a-bank-import.md).

## Built

- **Bank tab in Accounting:**
  - one card per bank account: the bank, name, last 4 digits, the statement balance and date, and "9 to match" or "All matched";
  - the lines with To match / Matched / Left out / All, search, and money in and out in separate columns.
- **Add a bank account** by tapping the bank (FNB, Absa, Standard Bank, Nedbank, Capitec, Investec, TymeBank, Discovery Bank, other). The first links to the books' Bank account; later ones get their own 10xx account. Only the last 4 digits are kept.
- **Bring in a statement:**
  - drop or choose an OFX or CSV file;
  - see "23 new transactions from … to … · 2 already here, skipped", with already-here lines greyed;
  - rows we couldn't read are listed by number;
  - when we can't tell the columns, pick them and read again;
  - nothing is saved until _Bring in 23 transactions_, and an _Undo_ follows.
- **Leave out** a line with a reason in one tap ("Transfer between our own accounts", "Already in the books", "Not business money") or in your own words; _Put back_ undoes it.

## Verified

- **Parser** (unit tests):
  - amounts such as `1 234,56`, `R 1 234.56`, `(500.00)`, `500.00 Dr`, `1.234.567,8`;
  - dates such as `2026/12/24`, `24/12/2026`, `24 Dec 2026` and `20261224`, with impossible dates refused;
  - FNB-style files with lines before the header; Capitec-style money in, money out and fee; Absa-style semicolons and comma decimals with a totals row ignored; files with no header; OFX v1 and v2; a byte-order mark and Windows-1252 text.
- **Import:**
  - the preview saves nothing;
  - the same file twice adds nothing, an overlapping file adds only the new line, and two real R50 fees on one day stay two;
  - OFX transaction ids prevent duplicates;
  - a person's column choices are used; a PDF is refused;
  - lines can be left out and put back; a statement can be removed unless a line on it is matched.
- **Access:** finance can import; staff see nothing; finance in Julocode can't see Ekasi's bank; another group can't see any bank rows, even at the database.
- **Web:** adding an account; the preview with "Already here", bringing in and undoing; picking columns; leaving a line out in one tap.

## Rating

**Ease of use 10/10 · against the leaders 10/10.**

## Still to come

- Matching lines to the books, with suggestions and rules (33B).
- Reconciling a month and bank feeds (33C).
