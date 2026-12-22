# Sprint 22A: Quote builder

- **Goal:** Write a quote on the page, the way the client will see it, with South African VAT done for you.
- **Status:** Done.
- **Done when:** A quote starts from a deal or a client, its lines come from saved items or a description, VAT and totals are right per line, and it prints cleanly.

Competitor review: [sprint-22a](competitor-reviews/sprint-22a-quote-builder.md). Previews: [previews/sprint-22a](previews/sprint-22a/). Decision: [ADR-0046](../adr/0046-quotes-vat-and-billing-module.md); AI drafts, humans approve ([ADR-0011](../adr/README.md)).

## Leader review (summary)

| Leaders do                                                                                                                                                                                                                         | Their gap                                                                                                                                                                 | We built                                                                                                                                                                                                                        |
| ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Xero: quotes from a template or a copy, items and prices fill in, online accept, quote to invoice. Zoho: branded templates, taxes and discounts per line, portal approval, Zoho Sign. Sage (SA): quotes and estimates to invoices. | You fill a form and preview it elsewhere; nothing turns a description into priced lines; one subscription per company; quotes sit apart from deals and the client's page. | The quote is the page you type on; VAT per line with zero-rated and exempt; "Write the lines for me" priced only from your items; each company's own numbers and details; quotes from a deal or a client, on the client's page. |

## Delivered

- **API (new Billing module):**
  - each company's details, VAT registration and number, numbering, validity and terms;
  - quotes: start (from a deal or client), save the whole draft with a version check, duplicate, remove, list and search;
  - VAT per line on the server (15%, zero-rated, exempt; none if not registered), totals and a summary by VAT kind;
  - saved items with prices, most used first;
  - "Write the lines for me": suggested lines priced only from saved items or amounts in the text; nothing saved;
  - the client's last "Bill to" remembered per company; quotes on the client's page;
  - Sales publishes `DealDirectory`; actions published for My Buddy.
- **Web:**
  - Quotes in the menu, a searchable list and "New quote";
  - the editor: logo and company details, the client, lines typed on the page with saved items offered as you type, headings, discounts, VAT per line, "Prices I type include VAT", totals that move as you type, notes and terms, saving by itself, "Print or save as PDF", duplicate;
  - the VAT question asked once, on the first quote;
  - "Make a quote" on a deal, "New quote" on a client's page;
  - Settings → Quote details and terms.

## Verified

- **API:** VAT maths (excluding and including VAT, rounding to the cent, discounts, zero-rated, exempt, not registered, lines adding up to totals) and 9 feature tests:
  - details and VAT number checks, and who may change them;
  - numbering per company (EKA-Q0001, then Julocode's own Q-0001);
  - a refused stale save; "Bill to" remembered;
  - a quote from a deal, on the client's page; another company's deal refused;
  - items found, counted once, and another company's item never linked;
  - suggested lines without AI and with AI, where a made-up price is dropped and a price stated in the text is kept;
  - cross-tenant: another company and another group get "not found" or "not allowed".
- **Web:** the same sums as the server; totals as you type and the draft saving by itself; the VAT question; adding ticked suggestions; the list and "New quote".

## Rating (ease of use / against the leaders)

**9 / 9.**

- **Why:** you type on the quote itself and see what the client will get, VAT is right per line without thinking about it, and a description becomes priced lines you check, with prices only from your own list.
- **Not 10:** approval, sending and online acceptance come in 22B, and there's no phone editor yet (a quick quote from the phone fits with the phone work in Sprint 23).
