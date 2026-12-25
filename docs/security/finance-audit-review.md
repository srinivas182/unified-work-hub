# Finance audit trail review (Sprint 39B)

Reviewed 25 December 2026. Each route that changes finance data, with what the audit log records, or why it needs nothing. `FinanceAuditTrailTest` fails if a finance write route is added without being reviewed here (the list in `apps/api/tests/Feature/Audit/finance-write-routes.php`).

## Gaps closed in this review

- Renaming a bank account (`accounting.bank_account.changed`).
- Putting back an ignored bank line (`accounting.bank_line.restored`).
- Changing a budget line (`accounting.budget.changed`).
- Changing the VAT period category (`accounting.vat.category_changed`).
- Dismissing a sync problem (`accounting.sync.issue_dismissed`).
- Working a pay run out again (`payroll.run.refreshed`).
- Taking back a pay run approval request (`payroll.run.approval_withdrawn`).

## Routes

Where the column names a service, that service records the event.

| Route                                                            | Method | What's recorded                                                      |
| ---------------------------------------------------------------- | ------ | -------------------------------------------------------------------- |
| `accounting/accounts`                                            | POST   | Accounts::create                                                     |
| `accounting/accounts/{account}`                                  | PUT    | Accounts::update                                                     |
| `accounting/accounts/{account}/archive`                          | POST   | Accounts::archive                                                    |
| `accounting/accounts/{account}/restore`                          | POST   | Accounts::restore                                                    |
| `accounting/bank-accounts`                                       | POST   | BankStatements::add                                                  |
| `accounting/bank-accounts/{bankAccount}`                         | PUT    | accounting.bank_account.changed                                      |
| `accounting/bank-accounts/{bankAccount}/feed`                    | DELETE | BankFeeds::disconnect                                                |
| `accounting/bank-accounts/{bankAccount}/feed/connect`            | POST   | accounting.bank_feed.connected (on return from the bank)             |
| `accounting/bank-accounts/{bankAccount}/feed/sync`               | POST   | exempt: fetches bank lines; each match is audited                    |
| `accounting/bank-accounts/{bankAccount}/import`                  | POST   | BankStatements::import                                               |
| `accounting/bank-accounts/{bankAccount}/match-sure`              | POST   | Matcher::matchSure                                                   |
| `accounting/bank-accounts/{bankAccount}/months/{month}/sign-off` | POST   | Reconciliation::signOff                                              |
| `accounting/bank-accounts/{bankAccount}/months/{month}/undo`     | POST   | Reconciliation::undo                                                 |
| `accounting/bank-accounts/{bankAccount}/preview`                 | POST   | exempt: reads a file, saves nothing                                  |
| `accounting/bank-feed/complete`                                  | POST   | BankFeeds::complete                                                  |
| `accounting/bank-imports/{import}`                               | DELETE | BankStatements::undoImport                                           |
| `accounting/bank-lines/{line}/ignore`                            | POST   | BankStatements::ignore                                               |
| `accounting/bank-lines/{line}/match`                             | POST   | Matcher::match                                                       |
| `accounting/bank-lines/{line}/restore`                           | POST   | accounting.bank_line.restored                                        |
| `accounting/bank-lines/{line}/unmatch`                           | POST   | Matcher::unmatch                                                     |
| `accounting/bank-rules`                                          | POST   | BankRules::create                                                    |
| `accounting/bank-rules/{rule}`                                   | PUT    | BankRules::update                                                    |
| `accounting/bank-rules/{rule}`                                   | DELETE | BankRules::delete                                                    |
| `accounting/books`                                               | POST   | Books::setUp                                                         |
| `accounting/books/close`                                         | POST   | Books::close                                                         |
| `accounting/books/reopen`                                        | POST   | Books::reopen                                                        |
| `accounting/budgets`                                             | POST   | Budgets::create                                                      |
| `accounting/budgets/{budget}`                                    | DELETE | Budgets::delete                                                      |
| `accounting/budgets/{budget}/rows`                               | PUT    | accounting.budget.changed                                            |
| `accounting/catch-up`                                            | POST   | accounting.posting.caught_up                                         |
| `accounting/journals`                                            | POST   | Ledger::post                                                         |
| `accounting/journals/{entry}/reverse`                            | POST   | Ledger::reverse                                                      |
| `accounting/mappings`                                            | PUT    | accounting.mapping.changed                                           |
| `accounting/move-over/customers`                                 | POST   | accounting.move_over.customers                                       |
| `accounting/move-over/invoices`                                  | POST   | accounting.move_over.invoices                                        |
| `accounting/move-over/opening-balances`                          | PUT    | accounting.journal.posted (opening balances)                         |
| `accounting/move-over/opening-balances/file`                     | POST   | exempt: reads a file, saves nothing                                  |
| `accounting/opening-balances`                                    | PUT    | Ledger::openingBalances                                              |
| `accounting/payroll-journals/file`                               | POST   | PayrollJournals::importFile                                          |
| `accounting/payroll-journals/file/preview`                       | POST   | exempt: reads a file, saves nothing                                  |
| `accounting/payroll-journals/runs/{run}`                         | POST   | PayrollJournals::import                                              |
| `accounting/payroll-journals/source`                             | PUT    | PayrollJournals::choose                                              |
| `accounting/sync`                                                | DELETE | AccountingSync::disconnect                                           |
| `accounting/sync/complete`                                       | POST   | AccountingSync::complete                                             |
| `accounting/sync/connect`                                        | POST   | accounting.sync.connected (on return from the provider)              |
| `accounting/sync/issues/{issue}`                                 | DELETE | accounting.sync.issue_dismissed                                      |
| `accounting/sync/login`                                          | POST   | AccountingSync::login                                                |
| `accounting/sync/organisation`                                   | PUT    | accounting.sync.connected                                            |
| `accounting/sync/run`                                            | POST   | exempt: runs the sync; each change is linked and logged in sync runs |
| `accounting/sync/settings`                                       | PUT    | AccountingSync::configure                                            |
| `accounting/vat/category`                                        | PUT    | accounting.vat.category_changed                                      |
| `accounting/vat/{to}/submit`                                     | POST   | Vat201::submit                                                       |
| `accounting/vat/{to}/undo`                                       | POST   | Vat201::undo                                                         |
| `billing/invoices`                                               | POST   | Invoices::create                                                     |
| `billing/invoices/{invoice}`                                     | PUT    | exempt: draft edits; issuing is billing.invoice.issued               |
| `billing/invoices/{invoice}`                                     | DELETE | exempt: draft edits; issuing is billing.invoice.issued               |
| `billing/invoices/{invoice}/credit`                              | POST   | Invoices::credit                                                     |
| `billing/invoices/{invoice}/issue`                               | POST   | Invoices::issue                                                      |
| `billing/invoices/{invoice}/payments`                            | POST   | Payments::record                                                     |
| `billing/invoices/{invoice}/remind`                              | POST   | PaymentReminders::now                                                |
| `billing/invoices/{invoice}/send`                                | POST   | InvoiceSending::send                                                 |
| `billing/items`                                                  | POST   | Items::create                                                        |
| `billing/items/{item}`                                           | PATCH  | Items::update                                                        |
| `billing/payments/{payment}`                                     | DELETE | Payments::remove                                                     |
| `billing/quotes`                                                 | POST   | Quotes::create                                                       |
| `billing/quotes/write-lines`                                     | POST   | exempt: AI drafts lines, saves nothing                               |
| `billing/quotes/{quote}`                                         | PUT    | Quotes::save                                                         |
| `billing/quotes/{quote}`                                         | DELETE | Quotes::delete                                                       |
| `billing/quotes/{quote}/answer`                                  | POST   | billing.quote.answered                                               |
| `billing/quotes/{quote}/duplicate`                               | POST   | Quotes::duplicate                                                    |
| `billing/quotes/{quote}/invoice`                                 | POST   | Invoices::fromQuote                                                  |
| `billing/quotes/{quote}/send`                                    | POST   | QuoteSending::send                                                   |
| `billing/quotes/{quote}/submit`                                  | POST   | QuoteSending::submit                                                 |
| `billing/settings`                                               | PUT    | BillingSettings::update                                              |
| `billing/statements/schedule`                                    | PUT    | Statements::setDay                                                   |
| `billing/statements/send-all`                                    | POST   | Statements::sendAll                                                  |
| `billing/statements/{client}/send`                               | POST   | Statements::send                                                     |
| `billing/webhooks/payfast/{attempt}`                             | POST   | billing.payment.recorded (signature checked)                         |
| `billing/webhooks/paystack`                                      | POST   | billing.payment.recorded (signature checked)                         |
| `invoice-links/{token}/pay`                                      | POST   | exempt: starts a payment; the result is billing.payment.recorded     |
| `payroll/emp201/{period}`                                        | PUT    | Emp201::markSubmitted                                                |
| `payroll/employees`                                              | POST   | Employees::add                                                       |
| `payroll/employees/{employee}`                                   | PUT    | Employees::update                                                    |
| `payroll/employees/{employee}/items`                             | PUT    | Employees::setItems                                                  |
| `payroll/employees/{employee}/preview`                           | POST   | exempt: works out a payslip, saves nothing                           |
| `payroll/items`                                                  | POST   | PayItems::create                                                     |
| `payroll/items/{item}`                                           | PUT    | PayItems::update                                                     |
| `payroll/payslips/{line}`                                        | PUT    | PayRuns::updateLine                                                  |
| `payroll/runs`                                                   | POST   | PayRuns::create                                                      |
| `payroll/runs/{run}`                                             | DELETE | PayRuns::remove                                                      |
| `payroll/runs/{run}/approval`                                    | POST   | payroll.run.approval_asked / payroll.run.approval_withdrawn          |
| `payroll/runs/{run}/approval`                                    | DELETE | payroll.run.approval_asked / payroll.run.approval_withdrawn          |
| `payroll/runs/{run}/finalise`                                    | POST   | PayRuns::finalise                                                    |
| `payroll/runs/{run}/refresh`                                     | POST   | payroll.run.refreshed                                                |
| `payroll/settings`                                               | PUT    | PayrollSetup::update                                                 |
| `purchasing/bank-accounts/{account}/reject`                      | POST   | purchasing.supplier.bank_rejected                                    |
| `purchasing/bank-accounts/{account}/verify`                      | POST   | purchasing.supplier.bank_verified                                    |
| `purchasing/connections`                                         | POST   | SupplierConnections::create                                          |
| `purchasing/connections/{connection}/approve`                    | POST   | SupplierConnections::approve                                         |
| `purchasing/connections/{connection}/status`                     | PUT    | SupplierConnections::setStatus                                       |
| `purchasing/orders`                                              | POST   | PurchaseOrders::create                                               |
| `purchasing/orders/{order}`                                      | PUT    | PurchaseOrders::save                                                 |
| `purchasing/orders/{order}/cancel`                               | POST   | PurchaseOrders::cancel                                               |
| `purchasing/orders/{order}/close`                                | POST   | PurchaseOrders::close                                                |
| `purchasing/orders/{order}/messages`                             | POST   | PurchaseOrders::message                                              |
| `purchasing/orders/{order}/receive`                              | POST   | Receiving::receive                                                   |
| `purchasing/orders/{order}/send`                                 | POST   | PurchaseOrders::send                                                 |
| `purchasing/photos`                                              | POST   | exempt: stores a photo for a draft request                           |
| `purchasing/photos/{photo}/read`                                 | POST   | exempt: AI reads a photo, saves a draft only                         |
| `purchasing/requests`                                            | POST   | PurchaseRequests::create                                             |
| `purchasing/requests/{purchaseRequest}`                          | PUT    | PurchaseRequests::save                                               |
| `purchasing/requests/{purchaseRequest}/cancel`                   | POST   | PurchaseRequests::cancel                                             |
| `purchasing/requests/{purchaseRequest}/order`                    | POST   | PurchaseOrders::fromRequest                                          |
| `purchasing/requests/{purchaseRequest}/submit`                   | POST   | PurchaseRequests::submit                                             |
| `purchasing/settings`                                            | PUT    | PurchasingSettings::update                                           |
| `purchasing/supplier-invoices`                                   | POST   | SupplierInvoices::upload                                             |
| `purchasing/supplier-invoices/{invoice}`                         | PATCH  | SupplierInvoices::update                                             |
| `purchasing/supplier-invoices/{invoice}/confirm`                 | POST   | SupplierInvoices::confirm                                            |
| `purchasing/supplier-invoices/{invoice}/messages`                | POST   | SupplierInvoices::message                                            |
| `purchasing/supplier-invoices/{invoice}/reject`                  | POST   | SupplierInvoices::reject                                             |
| `purchasing/suppliers`                                           | POST   | Suppliers::create                                                    |
| `purchasing/suppliers/{supplier}`                                | PATCH  | Suppliers::update                                                    |
| `purchasing/suppliers/{supplier}/bank`                           | POST   | purchasing.supplier.bank_requested                                   |
| `purchasing/suppliers/{supplier}/documents`                      | POST   | Suppliers::staffDocument                                             |
| `purchasing/suppliers/{supplier}/link`                           | POST   | Suppliers::shareLink                                                 |
| `purchasing/webhook-deliveries/{delivery}/resend`                | POST   | exempt: resends a delivery; deliveries are logged                    |
| `quote-links/{token}/accept`                                     | POST   | billing.quote.answered                                               |
| `quote-links/{token}/decline`                                    | POST   | billing.quote.answered                                               |
| `quote-links/{token}/questions`                                  | POST   | exempt: a client question, kept on the quote                         |
| `supplier-api/orders/{order}/answer`                             | POST   | SupplierPortal::answerAs                                             |
| `supplier-api/orders/{order}/invoice`                            | POST   | SupplierPortal::invoiceAs                                            |
| `supplier-api/orders/{order}/messages`                           | POST   | exempt: a supplier message, kept on the order                        |
| `supplier-links/{token}/bank`                                    | POST   | purchasing.supplier.bank_requested                                   |
| `supplier-links/{token}/connections`                             | POST   | SupplierConnections::request                                         |
| `supplier-links/{token}/connections/{connection}/reveal`         | POST   | SupplierConnections::reveal                                          |
| `supplier-links/{token}/connections/{connection}/rotate`         | POST   | SupplierConnections::rotate                                          |
| `supplier-links/{token}/connections/{connection}/webhook`        | PUT    | SupplierConnections::setWebhook                                      |
| `supplier-links/{token}/details`                                 | PUT    | SupplierPortal::details                                              |
| `supplier-links/{token}/documents`                               | POST   | exempt: a supplier document, kept on the order                       |
| `supplier-links/{token}/orders/{order}/answer`                   | POST   | SupplierPortal::answer                                               |
| `supplier-links/{token}/orders/{order}/invoice`                  | POST   | SupplierPortal::invoice                                              |
| `supplier-links/{token}/orders/{order}/messages`                 | POST   | exempt: a supplier message, kept on the order                        |
