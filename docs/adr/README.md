# Architecture decision records

| #    | Decision                                                                                                                                | Status                           |
| ---- | --------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------- |
| 0001 | [Record architecture decisions](0001-record-architecture-decisions.md)                                                                  | Accepted                         |
| 0002 | [Cell-based architecture](0002-cell-based-architecture.md)                                                                              | Accepted                         |
| 0003 | [Modular monolith: Laravel, API-only](0003-modular-monolith-laravel-api.md)                                                             | Accepted                         |
| 0004 | [PostgreSQL shared schema with row-level security](0004-postgresql-shared-schema-with-rls.md)                                           | Accepted                         |
| 0005 | [Monorepo with pnpm workspaces and Turborepo](0005-monorepo-structure.md)                                                               | Accepted                         |
| 0006 | [React and TypeScript for the web app](0006-react-typescript-web-app.md)                                                                | Accepted                         |
| 0007 | [React Native with Expo for the mobile app](0007-react-native-expo-mobile-app.md)                                                       | Accepted                         |
| 0008 | [Workflows, forms and industry packs as data](0008-workflows-and-industry-packs-as-data.md)                                             | Accepted                         |
| 0009 | [Built-in accounting and payroll, with optional sync](0009-built-in-accounting-and-payroll.md)                                          | Accepted                         |
| 0010 | [Cloud provider](0010-cloud-provider.md)                                                                                                | Accepted (interim: DigitalOcean) |
| 0011 | [AI drafts, humans approve](0011-ai-drafts-humans-approve.md)                                                                           | Accepted                         |
| 0012 | [Zero-downtime release strategy](0012-zero-downtime-release-strategy.md)                                                                | Accepted                         |
| 0013 | [Sign-in accounts live in each cell](0013-identity-per-cell.md)                                                                         | Accepted                         |
| 0014 | [Secure cookies for web, short-lived tokens for mobile](0014-web-cookie-sessions-mobile-tokens.md)                                      | Accepted                         |
| 0015 | [Control plane runs from the same codebase](0015-control-plane-in-same-codebase.md)                                                     | Accepted                         |
| 0016 | [Cloudflare for SaaS at the edge](0016-edge-cloudflare-for-saas.md)                                                                     | Accepted                         |
| 0017 | [Tenant context in session-level database settings](0017-tenant-context-session-settings.md)                                            | Accepted (amends 0004)           |
| 0018 | [Company web addresses, branding and custom domains](0018-company-addresses-branding-and-custom-domains.md)                             | Accepted                         |
| 0019 | [Supplier invoices, vendor API and e-invoicing](0019-supplier-invoices-vendor-api-and-e-invoicing.md)                                   | Accepted                         |
| 0020 | [Permission engine, guests, hidden fields and the audit log](0020-permission-engine-guests-and-audit-log.md)                            | Accepted                         |
| 0021 | [HQ console, packages and the first production cell](0021-hq-console-packages-and-production-cell.md)                                   | Accepted                         |
| 0022 | [Jobs and tasks](0022-jobs-and-tasks.md)                                                                                                | Accepted                         |
| 0023 | [Unified inbox (email)](0023-unified-inbox-email.md)                                                                                    | Accepted                         |
| 0024 | [WhatsApp, team chat, live updates and push](0024-whatsapp-team-chat-and-live-updates.md)                                               | Accepted                         |
| 0025 | [Calendar, documents and e-signature v1](0025-calendar-documents-e-signature.md)                                                        | Accepted                         |
| 0026 | [Approvals, time targets and escalation](0026-approvals-time-targets-escalation.md)                                                     | Accepted                         |
| 0027 | [Dashboards, search, morning summary and offline jobs](0027-dashboards-search-offline.md)                                               | Accepted                         |
| 0028 | [Workflow engine](0028-workflow-engine.md)                                                                                              | Accepted                         |
| 0029 | [Visual builder, suggestions and group rules](0029-visual-builder.md)                                                                   | Accepted                         |
| 0030 | [Drafting workflows from words and voice, custom job fields and company wording](0030-ai-drafting-custom-fields-wording.md)             | Accepted                         |
| 0031 | [Request routing, linked jobs, work orders and a shared client list](0031-routing-and-work-between-companies.md)                        | Accepted                         |
| 0032 | [Setup from a description, the built-in guide, template studio v1 and personal preferences](0032-setup-guide-template-studio.md)        | Accepted                         |
| 0033 | [Ideas and issues, imports for moving over, and the acceptance workspace](0033-feedback-imports-acceptance.md)                          | Accepted                         |
| 0034 | [One answer when the same person is asked at consecutive approval steps](0034-one-answer-for-consecutive-steps.md)                      | Accepted                         |
| 0035 | [Acceptance rehearsals and query budgets for every new module](0035-acceptance-as-a-habit.md)                                           | Accepted                         |
| 0036 | [Grouped navigation, quick bar and a visual language](0036-navigation-and-visual-language.md)                                           | Accepted                         |
| 0037 | [Tasks inside jobs, bulk changes and visual work screens](0037-tasks-in-jobs-and-visual-work.md)                                        | Accepted                         |
| 0038 | [Build workflows by chat, edit them as sentences](0038-chat-first-builder.md)                                                           | Accepted                         |
| 0039 | [Sign in with Google, Microsoft or a passkey; see the app as someone else](0039-social-sign-in-passkeys-and-view-as.md)                 | Accepted                         |
| 0040 | [Chat like WhatsApp, saved replies, and an HQ overview](0040-chat-reactions-saved-replies-hq-overview.md)                               | Accepted                         |
| 0041 | [Change things where you see them: resize, drag, drill down, approve several](0041-direct-manipulation-and-drill-down.md)               | Accepted                         |
| 0042 | [Repeating jobs, reusable checklists, and showing speed](0042-recurring-jobs-checklists-and-speed.md)                                   | Accepted                         |
| 0043 | [One Integrations page, keys tested before saving, platform keys set in HQ](0043-integrations-hub-and-platform-keys.md)                 | Accepted                         |
| 0044 | [One page per client, a shared timeline contract, and sharing per client](0044-client-page-and-timeline.md)                             | Accepted                         |
| 0045 | [The sales board, and how modules publish their actions](0045-sales-board-and-module-actions.md)                                        | Accepted                         |
| 0046 | [Quotes, South African VAT and the Billing module](0046-quotes-vat-and-billing-module.md)                                               | Accepted                         |
| 0047 | [Quote approval, sending, and the client's answer](0047-quote-approval-sending-and-acceptance.md)                                       | Accepted                         |
| 0048 | [Invoices, credit notes and the VAT summary](0048-invoices-credit-notes-and-vat-summary.md)                                             | Accepted                         |
| 0049 | [Online payments, who owes us, and payment reminders](0049-payments-receivables-and-reminders.md)                                       | Accepted                         |
| 0050 | [Purchase requests, purchase orders and goods received](0050-purchase-requests-orders-and-goods-received.md)                            | Accepted                         |
| 0051 | [Suppliers shared by the group, and a free supplier portal](0051-group-suppliers-and-supplier-portal.md)                                | Accepted                         |
| 0052 | [The supplier invoice inbox](0052-supplier-invoice-inbox.md)                                                                            | Accepted                         |
| 0053 | [Protecting supplier payments: bank changes, duplicates and three-way matching](0053-payment-protection.md)                             | Accepted                         |
| 0054 | [Project timeline: jobs inside a project, dependencies, critical path and baselines](0054-project-timeline.md)                          | Accepted                         |
| 0055 | [Timesheets: timer, weekly grid and weekly approval](0055-timesheets.md)                                                                | Accepted                         |
| 0056 | [Live cost against budget and billable hours to invoices](0056-job-costing.md)                                                          | Accepted                         |
| 0057 | [Supplier connections: approved keys and signed updates](0057-supplier-connections.md)                                                  | Accepted                         |
| 0058 | [Service desk: tickets are jobs with reply and fix time targets](0058-service-desk.md)                                                  | Accepted                         |
| 0059 | [Clients follow their tickets: help page, private link, replies the way they wrote, one-tap ratings](0059-client-portal-and-ratings.md) | Accepted                         |
| 0060 | [Help articles drafted from fixed tickets, checked by a person, shown before clients ask](0060-help-articles.md)                        | Accepted                         |
| 0061 | [Staff records with onboarding and leaving checklists built on job checklists](0061-staff-records-and-onboarding.md)                    | Accepted                         |
| 0062 | [Closing the Sprint 25 gaps: ticket threads, client photos, repeat questions, checklist "who"](0062-closing-sprint-25-gaps.md)          | Accepted                         |
| 0063 | [Leave types and balances with South African law built in](0063-leave-types-and-balances.md)                                            | Accepted                         |
| 0064 | [Leave requests, approvals and who's away](0064-leave-requests-approvals-and-whos-away.md)                                              | Accepted                         |
| 0065 | [Module manifest v1 and switching modules per company](0065-module-manifest-v1-and-company-modules.md)                                  | Accepted                         |
| 0066 | [Speed budgets held in every pull request](0066-speed-budgets.md)                                                                       | Accepted                         |
| 0067 | [Professional services pack: key dates, FICA documents, one-step billing](0067-professional-services-pack.md)                           | Accepted                         |
| 0068 | [Construction site module: variations, site logs, snags, safety](0068-construction-site.md)                                             | Accepted                         |
| 0069 | [First steps and founding-business trials](0069-first-steps-and-founding-trials.md)                                                     | Accepted                         |
| 0070 | [Property pack (units, leases, repairs, inspections)](0070-property-pack.md)                                                            | Accepted                         |
| 0071 | [Deliveries: dispatch board and proof of delivery](0071-deliveries-dispatch-and-proof.md)                                               | Accepted                         |
| 0072 | [Tracking links and fleet reminders](0072-tracking-and-fleet-reminders.md)                                                              | Accepted                         |
| 0073 | [Client IT: devices, support contracts and maintenance visits](0073-client-it-devices-and-contracts.md)                                 | Accepted                         |
| 0074 | [Packages and entitlements](0074-packages-and-entitlements.md)                                                                          | Accepted                         |
| 0075 | [Self sign-up and free trial](0075-self-sign-up-and-free-trial.md)                                                                      | Accepted                         |
| 0076 | [Subscriptions in rand](0076-subscriptions-in-rand.md)                                                                                  | Accepted                         |
| 0077 | [WhatsApp credit wallet](0077-whatsapp-credit-wallet.md)                                                                                | Accepted                         |
| 0078 | [Website and "build my hub"](0078-website-and-build-my-hub.md)                                                                          | Accepted                         |
| 0079 | [Idea board: duplicates caught, voters told, what's new](0079-idea-board-duplicates-and-whats-new.md)                                   | Accepted                         |
| 0080 | [Rewards for accepted ideas and confirmed bugs](0080-rewards-for-ideas-and-bugs.md)                                                     | Accepted                         |
| 0081 | [Website bot that only says what we wrote](0081-website-bot.md)                                                                         | Accepted                         |
| 0082 | [Security checks that run on every change](0082-security-guards-in-ci.md)                                                               | Accepted                         |
| 0083 | [Recovery drill in CI, one-group restore, and a status page](0083-recovery-drill-group-restore-and-status-page.md)                      | Accepted                         |
| 0084 | [Quarantine a workspace with two people's approval](0084-workspace-quarantine.md)                                                       | Accepted                         |
| 0085 | [POPIA rights people can use themselves, and a security-compromise log](0085-popia-self-service-rights-and-breach-log.md)               | Accepted                         |
| 0086 | [Books per company, a chart of accounts by industry, and closed months](0086-accounting-books-and-chart-of-accounts.md)                 | Accepted                         |
| 0087 | [A general ledger that is only ever added to](0087-general-ledger.md)                                                                   | Accepted                         |
| 0088 | [Invoices, payments and supplier invoices post to the books by themselves](0088-automatic-posting.md)                                   | Accepted                         |
| 0089 | [EN 16931 / Peppol e-invoices, and the group’s books side by side](0089-e-invoices-and-group-books.md)                                  | Accepted                         |
| 0090 | [Bank accounts and statement import](0090-bank-accounts-and-statement-import.md)                                                        | Accepted                         |
| 0091 | [Matching bank lines, and bank rules](0091-bank-matching-and-rules.md)                                                                  | Accepted                         |
| 0092 | [Reconciling a month, and bank feeds through Stitch](0092-reconciliation-and-bank-feeds.md)                                             | Accepted                         |
| 0093 | [Customer and supplier accounts, and ageing that agrees with the books](0093-customer-and-supplier-ageing.md)                           | Accepted                         |
| 0094 | [The VAT201 return, from the books](0094-vat201-from-the-books.md)                                                                      | Accepted                         |
| 0095 | [Client statements and reminders](0095-client-statements.md)                                                                            | Accepted                         |
| 0096 | [Profit and loss, balance sheet and cash flow](0096-financial-statements.md)                                                            | Accepted                         |
| 0097 | [Budgets against actuals](0097-budgets.md)                                                                                              | Accepted                         |
| 0098 | [Group consolidation](0098-group-consolidation.md)                                                                                      | Accepted                         |
| 0099 | [Two-way sync with other accounting software](0099-accounting-sync.md)                                                                  | Accepted                         |
| 0100 | [Sage (South Africa) and QuickBooks on the sync engine](0100-sage-quickbooks-sync.md)                                                   | Accepted                         |
| 0101 | [Moving over, and side by side during migration](0101-moving-over-side-by-side.md)                                                      | Accepted                         |
| 0102 | [Payroll foundations](0102-payroll-foundations.md)                                                                                      | Accepted                         |
| 0103 | [PAYE, UIF and SDL](0103-paye-uif-sdl.md)                                                                                               | Accepted                         |
| 0104 | [Pay runs and payslips](0104-pay-runs-and-payslips.md)                                                                                  | Accepted                         |
| 0105 | [EMP201 and bank payments](0105-emp201-and-bank-payments.md)                                                                            | Accepted                         |
| 0106 | [EMP501 and tax certificates](0106-emp501-and-tax-certificates.md)                                                                      | Accepted                         |
| 0107 | [Timesheets, leave and approval in pay runs](0107-time-leave-and-approval-in-pay-runs.md)                                               | Accepted                         |
| 0108 | [Payroll from elsewhere into the books](0108-payroll-from-elsewhere.md)                                                                 | Accepted                         |
| 0109 | [The finance dashboard](0109-finance-dashboard.md)                                                                                      | Accepted                         |
| 0110 | [The finance audit trail](0110-finance-audit-trail.md)                                                                                  | Accepted                         |
| 0111 | [Finance performance, and the specialist sign-off pack](0111-finance-performance-and-sign-off.md)                                       | Accepted                         |
| 0112 | [Stock: items, places and movements](0112-stock-items-places-movements.md)                                                              | Accepted                         |
| 0113 | [Reorders, and stock in purchasing](0113-reorders-and-purchasing.md)                                                                    | Accepted                         |
| 0114 | [Parts used on jobs](0114-parts-on-jobs.md)                                                                                             | Accepted                         |
| 0115 | [Assets and planned maintenance](0115-assets-and-planned-maintenance.md)                                                                | Accepted                         |
| 0116 | [Vehicles, their papers and the trip logbook](0116-vehicles-papers-and-trip-logbook.md)                                                 | Accepted                         |
| 0117 | [Equipment on the phone, labels and the SARS logbook](0117-assets-on-the-phone-labels-and-sars-logbook.md)                              | Accepted                         |
| 0118 | [Field visits and the dispatch board](0118-field-visits-and-dispatch-board.md)                                                          | Accepted                         |
| 0119 | [Job cards, photos and the client's signature](0119-job-cards-photos-signatures.md)                                                     | Accepted                         |
| 0120 | [Finishing a job with no signal, and sync](0120-field-offline-and-sync.md)                                                              | Accepted                         |
| 0121 | [Online bookings](0121-online-bookings.md)                                                                                              | Accepted                         |
| 0122 | [Contracts and renewal alerts](0122-contracts-and-renewal-alerts.md)                                                                    | Accepted                         |
| 0123 | [Expense claims with receipts and approvals](0123-expense-claims.md)                                                                    | Accepted                         |
| 0124 | [Compliance checks and certificates](0124-compliance-checks-and-certificates.md)                                                        | Accepted                         |
| 0125 | [POPIA records](0125-popia-records.md)                                                                                                  | Accepted                         |
| 0126 | [Starter templates batch 1](0126-starter-templates-batch-1.md)                                                                          | Accepted                         |
| 0127 | [Starter templates batch 2](0127-starter-templates-batch-2.md)                                                                          | Accepted                         |
| 0128 | [Public API keys and webhooks](0128-public-api-and-webhooks.md)                                                                         | Accepted                         |
| 0129 | [OneDrive and Google Drive; company sign-in (single sign-on)](0129-drives-and-single-sign-on.md)                                        | Accepted                         |
| 0130 | [SARS e-invoicing: readiness now, sending when the rules are final](0130-sars-e-invoicing-readiness.md)                                 | Accepted                         |
| 0131 | [Partner programme and referral tracking](0131-partner-programme.md)                                                                    | Accepted                         |
| 0132 | [Rewards v2 (badges, thanks by name) and the security bug bounty](0132-rewards-v2-and-bug-bounty.md)                                    | Accepted                         |
| 0133 | [Cells on demand (an enterprise cell in one step)](0133-cells-on-demand.md)                                                             | Accepted                         |
| 0134 | [Moving a workspace between cells](0134-moving-a-workspace-between-cells.md)                                                            | Accepted                         |
| 0135 | [Cell capacity, sign-up placement and the scale test](0135-capacity-and-scale-test.md)                                                  | Accepted                         |
| 0136 | [My Buddy, one assistant that drafts and the person confirms](0136-my-buddy.md)                                                         | Accepted                         |
| 0137 | [Company, group and HQ assistants](0137-company-group-and-hq-assistants.md)                                                             | Accepted                         |
| 0138 | [My Buddy on the phone and WhatsApp, and the acceptance run](0138-buddy-on-the-phone-and-whatsapp.md)                                   | Accepted                         |
| 0139 | [Hosting safeguards before real information, and copying a set-up](0139-hosting-safeguards-and-copying-a-setup.md)                      | Accepted                         |
| 0140 | [Import centre and the pilot’s starting point](0140-import-centre-and-pilot-baseline.md)                                                | Accepted                         |
| 0141 | [Go live](0141-go-live.md)                                                                                                              | Accepted                         |
| 0142 | [Pilot board, weekly check-ins and fast fixes](0142-pilot-board-check-ins-and-fast-fixes.md)                                            | Accepted                         |
| 0143 | [Pilot results and the launch scope](0143-pilot-results-and-launch-scope.md)                                                            | Accepted                         |
| 0144 | [Launch readiness](0144-launch-readiness.md)                                                                                            | Accepted                         |
| 0145 | [Public launch](0145-public-launch.md)                                                                                                  | Accepted                         |
| 0146 | [Numbers on every page](0146-numbers-on-every-page.md)                                                                                  | Accepted                         |
| 0147 | [The right visual for each number](0147-the-right-visual-for-each-number.md)                                                            | Accepted                         |
| 0148 | [Pages follow the companies a person works in](0148-pages-follow-the-companies-a-person-works-in.md)                                    | Accepted                         |
| 0149 | [Deleting cancelled workspaces after 90 days](0149-deleting-cancelled-workspaces.md)                                                    | Accepted                         |
| 0150 | [The front door: real addresses, account limits, human check, two-step for key people, browser protections](0150-the-front-door.md)     | Accepted                         |
| 0151 | [HQ passkeys, idle sign-out and "confirm it's you"](0151-hq-passkeys-idle-and-confirm-it-is-you.md)                                     | Accepted                         |
| 0152 | [Phishing and abuse](0152-phishing-and-abuse.md)                                                                                        | Accepted                         |
| 0153 | [Malware scanning, payroll bank approval, per-workspace keys and locked backups](0153-files-payroll-keys-backups.md)                    | Accepted                         |
| 0154 | [Supply chain, security alerts and pinned outgoing calls](0154-supply-chain-alerts-and-outgoing-calls.md)                               | Accepted                         |
| 0155 | [Website builder in HQ, with server-rendered pages for search and answer engines](0155-website-builder-and-server-rendered-pages.md)    | Accepted                         |
| 0156 | [AI content engine with people approving every page](0156-ai-content-engine.md)                                                         | Accepted                         |
| 0157 | [Brand mark and a website page for each industry](0157-brand-mark-and-industry-pages.md)                                                | Accepted                         |
| 0158 | [Email sending set in HQ](0158-email-sending-set-in-hq.md)                                                                              | Accepted                         |
| 0159 | [Payment providers behind one dispatcher](0159-payment-providers-behind-one-dispatcher.md)                                              | Accepted                         |
| 0160 | [App-styled form controls over real browser fields](0160-app-styled-form-controls-over-real-fields.md)                                  | Accepted                         |
| 0161 | [Brevo's API as the default way to send email](0161-brevo-api-as-default-email-sending.md)                                              | Accepted                         |
| 0162 | [Readable forwarding addresses, one per company automatically](0162-readable-forwarding-addresses.md)                                   | Accepted                         |
| 0163 | [A choice of card provider for subscriptions (Paystack or Stripe)](0163-choice-of-card-provider-for-subscriptions.md)                   | Accepted                         |
| 0164 | [Spam protection for readable inbox addresses](0164-spam-protection-for-readable-inbox-addresses.md)                                    | Accepted                         |
| 0165 | [Add-ons on top of packages](0165-add-ons-on-top-of-packages.md)                                                                        | Accepted                         |
| 0166 | [Made-up addresses are never emailed; test servers show those emails instead](0166-made-up-addresses-and-test-emails.md)                | Accepted                         |
| 0167 | [Money safety: never charge twice, never lose a payment](0167-money-safety.md)                | Accepted                         |
| 0168 | [AI credits, and My Buddy can do everything people ask](0168-ai-credits-and-buddy-actions.md)                | Accepted                         |
| 0169 | [Paying suppliers: what's to pay, approval by amount, bank batches and remittances](0169-paying-suppliers.md) | Accepted                         |
| 0170 | [Workflows start from every module, not only jobs](0170-workflows-from-every-module.md)                | Accepted                         |
| 0171 | [Repeating and deposit invoices, undoing a pay run, and approver cover](0171-repeating-and-deposit-invoices-pay-run-undo-approver-cover.md) | Proposed                         |

Statuses: **Proposed** (awaiting approval), **Accepted**, **Open** (decision pending), **Superseded**.

To add a decision, copy the latest ADR, increment the number, and open a pull request.
