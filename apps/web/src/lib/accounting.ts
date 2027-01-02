import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';

/** Accounting (Sprint 32, ADR-0086). */
export interface Books {
  company_id: string;
  industry: string;
  industry_name: string;
  year_end_month: number;
  currency: string;
  starts_on: string;
  lock_date: string | null;
}

export interface Month {
  label: string;
  from: string;
  to: string;
  closed: boolean;
}

export interface FinancialYear {
  label: string;
  from: string;
  to: string;
  months: Month[];
}

export interface BooksView {
  books: Books | null;
  industries: { key: string; name: string; blurb: string }[];
  years: FinancialYear[];
  can_manage: boolean;
  can_reopen: boolean;
}

export type AccountType = 'asset' | 'liability' | 'equity' | 'income' | 'expense';

export interface Account {
  id: string;
  code: string;
  name: string;
  type: AccountType;
  subtype: string;
  system: boolean;
  system_key: string | null;
  description: string | null;
  intercompany: boolean;
  archived: boolean;
}

export const typeLabels: Record<AccountType, string> = {
  asset: 'What you own',
  liability: 'What you owe',
  equity: 'Owners’ share',
  income: 'Income',
  expense: 'Costs',
};

export const typeHints: Record<AccountType, string> = {
  asset: 'Assets: bank, debtors, equipment',
  liability: 'Liabilities: creditors, VAT, loans',
  equity: 'Equity: capital and profit kept',
  income: 'Money coming in from your work',
  expense: 'Cost of sales and running costs',
};

export const subtypeLabels: Record<string, string> = {
  bank: 'Bank or cash',
  receivable: 'Owed to you',
  current_asset: 'Other current asset',
  vat: 'VAT',
  stock: 'Stock',
  fixed_asset: 'Equipment and vehicles',
  non_current_asset: 'Long-term asset',
  payable: 'Owed to suppliers',
  current_liability: 'Other current liability',
  payroll: 'Payroll',
  non_current_liability: 'Long-term loan',
  equity: 'Equity',
  retained_earnings: 'Retained earnings',
  sales: 'Sales',
  other_income: 'Other income',
  cost_of_sales: 'Cost of sales',
  expense: 'Running cost',
  other_expense: 'Other cost',
};

export const subtypesByType: Record<AccountType, string[]> = {
  asset: ['bank', 'receivable', 'current_asset', 'stock', 'fixed_asset', 'non_current_asset'],
  liability: ['payable', 'current_liability', 'non_current_liability'],
  equity: ['equity'],
  income: ['sales', 'other_income'],
  expense: ['cost_of_sales', 'expense', 'other_expense'],
};

export const monthNames = [
  'January',
  'February',
  'March',
  'April',
  'May',
  'June',
  'July',
  'August',
  'September',
  'October',
  'November',
  'December',
];

export function useBooks(companyId: string | undefined) {
  return useQuery({
    queryKey: ['accounting-books', companyId],
    queryFn: async () =>
      (await getJson<{ data: BooksView }>(`accounting/books?company_id=${companyId}`)).data,
    enabled: Boolean(companyId),
  });
}

export function useAccounts(companyId: string | undefined, archived = false) {
  return useQuery({
    queryKey: ['accounting-accounts', companyId, archived],
    queryFn: async () =>
      (
        await getJson<{ data: Account[] }>(
          `accounting/accounts?company_id=${companyId}${archived ? '&archived=1' : ''}`,
        )
      ).data,
    enabled: Boolean(companyId),
  });
}

export function longDate(iso: string | null): string {
  if (!iso) return '';
  return new Date(`${iso}T00:00:00`).toLocaleDateString('en-ZA', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  });
}

export type EntryKind =
  | 'manual'
  | 'opening'
  | 'invoice'
  | 'credit_note'
  | 'payment'
  | 'supplier_invoice'
  | 'supplier_payment'
  | 'payroll'
  | 'payroll_import'
  | 'bank'
  | 'transfer'
  | 'reversal';

export interface EntrySummary {
  id: string;
  number: string;
  date: string;
  kind: EntryKind;
  memo: string;
  total_minor: number;
  source_type: string | null;
  source_id: string | null;
  reversed: boolean;
  reverses_id: string | null;
  by_platform: boolean;
}

export interface EntryDetail extends EntrySummary {
  posted_by: string | null;
  created_at: string;
  reverses: { id: string; number: string } | null;
  reversed_by: { id: string; number: string } | null;
  lines: {
    account_id: string;
    account: string;
    debit_minor: number;
    credit_minor: number;
    description: string | null;
  }[];
}

export interface TrialBalance {
  as_at: string;
  year_from: string;
  rows: {
    account_id: string;
    code: string;
    name: string;
    type: AccountType;
    debit_minor: number;
    credit_minor: number;
  }[];
  debit_minor: number;
  credit_minor: number;
  balanced: boolean;
}

export interface AccountLedger {
  account: Account;
  from: string;
  to: string;
  opening_minor: number;
  closing_minor: number;
  lines: {
    entry_id: string;
    number: string;
    date: string;
    kind: EntryKind;
    memo: string;
    debit_minor: number;
    credit_minor: number;
    balance_minor: number;
    source_type: string | null;
    source_id: string | null;
  }[];
}

export const kindLabels: Record<EntryKind, string> = {
  manual: 'Journal',
  opening: 'Opening balances',
  invoice: 'Invoice',
  credit_note: 'Credit note',
  payment: 'Payment',
  supplier_invoice: 'Supplier invoice',
  supplier_payment: 'Supplier payment',
  payroll: 'Pay run',
  payroll_import: 'Payroll from elsewhere',
  bank: 'Bank',
  transfer: 'Transfer',
  reversal: 'Reversal',
};

export function useTrialBalance(companyId: string | undefined, asAt: string) {
  return useQuery({
    queryKey: ['accounting-tb', companyId, asAt],
    queryFn: async () =>
      (
        await getJson<{ data: TrialBalance }>(
          `accounting/trial-balance?company_id=${companyId}&as_at=${asAt}`,
        )
      ).data,
    enabled: Boolean(companyId),
  });
}

export interface MappingRow {
  ref: string;
  name: string;
  account_id: string | null;
}

export interface Mappings {
  items: MappingRow[];
  suppliers: MappingRow[];
  methods: MappingRow[];
  defaults: { item: string; supplier: string; payment_method: string };
}

export interface PostingIssue {
  id: string;
  source_type: 'invoice' | 'payment' | 'supplier_invoice';
  source_id: string;
  label: string;
  problem: string;
  tries: number;
  since: string;
}

export function usePostingIssues(companyId: string | undefined) {
  return useQuery({
    queryKey: ['accounting-issues', companyId],
    queryFn: async () =>
      (await getJson<{ data: PostingIssue[] }>(`accounting/posting-issues?company_id=${companyId}`))
        .data,
    enabled: Boolean(companyId),
  });
}

/** Where a document the platform posted came from, for a link back. */
export function sourceLink(type: string | null, id: string | null): string | null {
  if (!type || !id) return null;
  if (type === 'invoice') return `/invoices/${id}`;
  if (type === 'supplier_invoice') return `/purchases/invoices/${id}`;
  if (type === 'pay_run') return `/payroll?run=${id}`;
  return null;
}

export interface GroupCompany {
  company_id: string;
  name: string;
  books: boolean;
  year_from?: string;
  balanced?: boolean;
  lock_date?: string | null;
  assets_minor?: number;
  liabilities_minor?: number;
  equity_minor?: number;
  income_minor?: number;
  costs_minor?: number;
  profit_minor?: number;
  owed_by_group_minor?: number;
  owes_group_minor?: number;
}

export interface GroupBooks {
  as_at: string;
  companies: GroupCompany[];
  between: { owed_to: number; owed_by: number; difference: number };
}

/* Banking (Sprint 33, ADR-0090). */

export type BankKey =
  'fnb' | 'absa' | 'standard' | 'nedbank' | 'capitec' | 'investec' | 'tyme' | 'discovery' | 'other';

export const bankNames: Record<BankKey, string> = {
  fnb: 'FNB',
  absa: 'Absa',
  standard: 'Standard Bank',
  nedbank: 'Nedbank',
  capitec: 'Capitec',
  investec: 'Investec',
  tyme: 'TymeBank',
  discovery: 'Discovery Bank',
  other: 'Other bank',
};

export interface BankAccountView {
  id: string;
  company_id: string;
  bank: BankKey;
  bank_label: string;
  name: string;
  number_last4: string | null;
  account: { id: string; code: string; name: string };
  summary: {
    new: number;
    matched: number;
    ignored: number;
    last_date: string | null;
    statement_balance_minor: number | null;
  } | null;
}

export type BankLineStatus = 'new' | 'matched' | 'ignored';

export interface BankLine {
  id: string;
  date: string;
  description: string;
  reference: string | null;
  amount_minor: number;
  balance_minor: number | null;
  status: BankLineStatus;
  entry_id: string | null;
  note: string | null;
  match_type?: MatchType | null;
  best?: Suggestion | null;
}

export type MatchType =
  'existing' | 'invoice' | 'supplier_invoice' | 'account' | 'rule' | 'transfer';

export interface Suggestion {
  type: MatchType;
  ref: string;
  label: string;
  detail: string;
  amount_minor: number;
  sure: boolean;
  score: number;
  account_id?: string | null;
  link?: string | null;
}

export interface BankRule {
  id: string;
  name: string;
  contains: string;
  direction: 'in' | 'out' | 'any';
  min_minor: number | null;
  max_minor: number | null;
  account: { id: string; code: string; name: string };
  vat: boolean;
  auto: boolean;
  times_used: number;
}

export const matchLabels: Record<MatchType, string> = {
  existing: 'Already in the books',
  invoice: 'Client paid',
  supplier_invoice: 'Supplier paid',
  account: 'To an account',
  rule: 'By a rule',
  transfer: 'Transfer',
};

export function useBankRules(companyId: string | undefined) {
  return useQuery({
    queryKey: ['bank-rules', companyId],
    queryFn: async () =>
      (await getJson<{ data: BankRule[] }>(`accounting/bank-rules?company_id=${companyId}`)).data,
    enabled: Boolean(companyId),
  });
}

export type ColumnField =
  'date' | 'description' | 'reference' | 'amount' | 'money_in' | 'money_out' | 'fee' | 'balance';
export type ColumnMapping = Record<ColumnField, number | null>;

export interface StatementPreview {
  format: 'csv' | 'ofx';
  headers: string[];
  mapping: ColumnMapping | null;
  lines: (Omit<BankLine, 'id' | 'status' | 'entry_id' | 'note'> & { duplicate: boolean })[];
  errors: { row: number; problem: string }[];
  new: number;
  duplicates: number;
  date_from: string | null;
  date_to: string | null;
  shown: number;
}

export interface BankImport {
  id: string;
  source: 'csv' | 'ofx' | 'feed';
  file_name: string | null;
  added: number;
  duplicates: number;
  date_from: string | null;
  date_to: string | null;
  created_at: string;
  auto_matched?: number;
}

export function useBankAccounts(companyId: string | undefined) {
  return useQuery({
    queryKey: ['bank-accounts', companyId],
    queryFn: async () =>
      (
        await getJson<{ data: BankAccountView[] }>(
          `accounting/bank-accounts?company_id=${companyId}`,
        )
      ).data,
    enabled: Boolean(companyId),
  });
}

export function useBankLines(
  bankAccountId: string | undefined,
  status: BankLineStatus | 'all',
  search: string,
) {
  return useQuery({
    queryKey: ['bank-lines', bankAccountId, status, search],
    queryFn: async () => {
      const q = new URLSearchParams({ limit: '100' });
      if (status !== 'all') q.set('status', status);
      if (search.trim()) q.set('search', search.trim());
      return getJson<{ data: BankLine[]; meta: { total: number; sure?: number } }>(
        `accounting/bank-accounts/${bankAccountId}/lines?${q.toString()}`,
      );
    },
    enabled: Boolean(bankAccountId),
  });
}

/** The statement as a form, with a person's column choices if they made any. */
export function statementForm(file: File, mapping?: ColumnMapping | null): FormData {
  const body = new FormData();
  body.append('file', file, file.name);
  if (mapping) {
    for (const [field, column] of Object.entries(mapping)) {
      if (column !== null) body.append(`mapping[${field}]`, String(column));
    }
  }
  return body;
}

export const columnLabels: Record<ColumnField, string> = {
  date: 'Date',
  description: 'Description',
  reference: 'Reference',
  amount: 'Amount (in and out)',
  money_in: 'Money in',
  money_out: 'Money out',
  fee: 'Bank fee',
  balance: 'Balance',
};

/** The first words of a description that are likely to repeat next month ("DEBIT ORDER TELKOM"). */
export function ruleText(description: string): string {
  const words = description
    .split(/\s+/)
    .filter((w) => w.length > 0 && !/\d{4,}/.test(w))
    .slice(0, 3);
  return words.join(' ').slice(0, 80);
}

/* Reconciling and bank feeds (Sprint 33C, ADR-0092). */

export interface ReconcileMonth {
  month: string;
  label: string;
  from: string;
  to: string;
  statement_balance_minor: number | null;
  statement_balance_from: 'statement' | 'entered' | null;
  books_balance_minor: number;
  unpresented: {
    entry_id: string;
    number: string;
    date: string;
    memo: string;
    amount_minor: number;
  }[];
  unpresented_minor: number;
  to_match: number;
  to_match_minor: number;
  left_out_minor: number;
  matched: number;
  auto_matched: number;
  difference_minor: number | null;
  reconciled: boolean;
  signed: { by: string; at: string; statement_balance_minor: number; note: string | null } | null;
}

export interface MonthSummary {
  month: string;
  label: string;
  to_match: number;
  reconciled: boolean;
  signed: boolean;
}

export interface FeedView {
  available: boolean;
  feed: {
    provider: string;
    status: 'connected' | 'reconnect';
    last_synced_at: string | null;
    last_error: string | null;
  } | null;
}

export function useBankFeed(bankAccountId: string | undefined) {
  return useQuery({
    throwOnError: false, // a small extra: it stays hidden if this fails
    queryKey: ['bank-feed', bankAccountId],
    queryFn: async () =>
      (await getJson<{ data: FeedView }>(`accounting/bank-accounts/${bankAccountId}/feed`)).data,
    enabled: Boolean(bankAccountId),
  });
}

/** "2 hours ago", "just now". */
export function ago(iso: string | null, now: number = Date.now()): string {
  if (!iso) return 'not yet';
  const mins = Math.round((now - new Date(iso).getTime()) / 60000);
  if (mins < 2) return 'just now';
  if (mins < 60) return `${mins} minutes ago`;
  const hours = Math.round(mins / 60);
  if (hours < 24) return `${hours} hour${hours === 1 ? '' : 's'} ago`;
  const days = Math.round(hours / 24);
  return `${days} day${days === 1 ? '' : 's'} ago`;
}

/* Customers and suppliers (Sprint 34A, ADR-0093). */

export type Side = 'debtors' | 'creditors';
export type Bucket = 'current' | 'days_1_30' | 'days_31_60' | 'days_61_90' | 'days_90_plus';
export const bucketLabels: Record<Bucket, string> = {
  current: 'Not due yet',
  days_1_30: '1–30 days late',
  days_31_60: '31–60 days',
  days_61_90: '61–90 days',
  days_90_plus: 'Over 90 days',
};
export const buckets: Bucket[] = [
  'current',
  'days_1_30',
  'days_31_60',
  'days_61_90',
  'days_90_plus',
];

export interface AgeingItem {
  id: string;
  number: string;
  kind: string;
  date: string;
  due_on: string;
  total_minor: number;
  owed_minor: number;
  days: number;
  bucket: Bucket;
  link: string | null;
}

export interface AgeingRow {
  contact_id: string | null;
  name: string;
  total_minor: number;
  buckets: Record<Bucket, number>;
  oldest_days: number;
  items: AgeingItem[];
}

export interface AgeingReport {
  side: Side;
  as_at: string;
  basis: 'due' | 'invoice';
  buckets: Record<Bucket, number>;
  total_minor: number;
  ledger_minor: number;
  other_postings: { kind: string; label: string; amount_minor: number }[];
  difference_minor: number;
  rows: AgeingRow[];
}

export interface ContactAccount {
  side: Side;
  contact_id: string;
  from: string;
  to: string;
  opening_minor: number;
  closing_minor: number;
  lines: {
    date: string;
    number: string;
    kind: string;
    memo: string;
    description: string | null;
    debit_minor: number;
    credit_minor: number;
    balance_minor: number;
    entry_id: string;
  }[];
}

/* VAT201 (Sprint 34B, ADR-0094). */

export type VatFieldKey =
  | 'f1'
  | 'f1a'
  | 'f2'
  | 'f2a'
  | 'f3'
  | 'f4'
  | 'f4a'
  | 'f13'
  | 'f14'
  | 'f14a'
  | 'f15'
  | 'f15a'
  | 'f19'
  | 'f20';

export interface VatPeriod {
  from: string;
  to: string;
  label: string;
  submitted: boolean;
  due: string;
  payable_minor: number | null;
}

export interface VatOverview {
  category: 'A' | 'B' | 'C' | null;
  categories: Record<'A' | 'B' | 'C', string>;
  periods: VatPeriod[];
}

export interface VatReturnView {
  from: string;
  to: string;
  label: string;
  fields: Record<VatFieldKey, number>;
  checks: { ok: boolean; text: string }[];
  documents: {
    output: {
      type: string;
      number: string;
      date: string;
      name: string | null;
      gross_minor: number;
      vat_minor: number;
      zero_minor: number;
      exempt_minor: number;
      link: string | null;
    }[];
    input: {
      type: string;
      number: string;
      date: string;
      name: string;
      vat_minor: number;
      capital: boolean;
    }[];
  };
  submitted: {
    at: string;
    by: string;
    reference: string | null;
    fields: Record<VatFieldKey, number>;
  } | null;
}

export function useVat(companyId: string | undefined) {
  return useQuery({
    queryKey: ['vat', companyId],
    queryFn: async () =>
      (await getJson<{ data: VatOverview }>(`accounting/vat?company_id=${companyId}`)).data,
    enabled: Boolean(companyId),
  });
}

/* Financial statements (Sprint 35A, ADR-0096). */

export interface ReportRow {
  account_id: string;
  code: string;
  name: string;
  amount_minor: number;
  compare_minor: number | null;
}
export interface ReportSection {
  key: string;
  label: string;
  rows: ReportRow[];
  total_minor: number;
  compare_minor: number | null;
}
export interface ProfitAndLoss {
  from: string;
  to: string;
  compare_from: string | null;
  compare_to: string | null;
  sections: ReportSection[];
  gross_profit_minor: number;
  net_profit_minor: number;
  compare_gross_minor: number | null;
  compare_net_minor: number | null;
}
export interface BalanceSheet {
  as_at: string;
  year_from: string;
  sections: ReportSection[];
  assets_minor: number;
  liabilities_minor: number;
  equity_minor: number;
  balanced: boolean;
  profit_this_year_minor: number;
}
export interface CashFlow {
  from: string;
  to: string;
  lines: { key: string; label: string; amount_minor: number }[];
  operating_minor: number;
  investing_minor: number;
  financing_minor: number;
  net_change_minor: number;
  cash_start_minor: number;
  cash_end_minor: number;
  agrees: boolean;
}

/* Budgets (Sprint 35B, ADR-0097). */

export interface BudgetGrid {
  id: string;
  name: string;
  year_from: string;
  months: string[];
  rows: {
    account_id: string;
    code: string;
    name: string;
    type: string;
    subtype: string;
    amounts: number[];
    total_minor: number;
  }[];
}
export interface BudgetCompare {
  from: string;
  to: string;
  rows: {
    account_id: string;
    code: string;
    name: string;
    type: string;
    budget_minor: number;
    actual_minor: number;
    difference_minor: number;
    better: boolean;
  }[];
  income: { budget: number; actual: number };
  costs: { budget: number; actual: number };
  profit: { budget: number; actual: number };
}

/* Group consolidation (Sprint 35C, ADR-0098). */

export interface ConsRow {
  key: string;
  code: string;
  name: string;
  amounts: Record<string, number>;
  eliminated_minor: number;
  group_minor: number;
  between: boolean;
}
export interface ConsSection {
  key: string;
  label: string;
  rows: ConsRow[];
  totals: Record<string, number>;
  eliminated_minor: number;
  group_minor: number;
}
export interface ConsolidatedReport {
  companies: { company_id: string; name: string }[];
  missing: string[];
  sections: ConsSection[];
  difference_minor: number;
  from?: string;
  to?: string;
  as_at?: string;
  profit?: Record<string, number>;
  profit_eliminated_minor?: number;
  group_profit_minor?: number;
  assets_minor?: number;
  liabilities_minor?: number;
  equity_minor?: number;
  balanced?: boolean;
}

/* Sync with Xero, Sage or QuickBooks (Sprint 36A, ADR-0099). */

export interface SyncCounts {
  sent_invoices: number;
  sent_payments: number;
  brought_invoices: number;
  brought_payments: number;
  matched: number;
}
export interface SyncStatus {
  available: { key: string; name: string; keys_connected: boolean; sign_in: 'page' | 'login' }[];
  connection: {
    provider: string;
    provider_name: string;
    organisation: string | null;
    status: 'choose' | 'setup' | 'connected' | 'reconnect';
    start_on: string | null;
    send: boolean;
    bring: boolean;
    sales_account: string | null;
    bank_account: string | null;
    bank_account_name: string | null;
    last_synced_at: string | null;
    last_error: string | null;
    next_sync_at: string | null;
  } | null;
  counts: SyncCounts;
  activity: {
    kind: 'invoice' | 'credit_note' | 'payment';
    origin: 'here' | 'there' | 'both';
    label: string | null;
    amount_minor: number | null;
    at: string;
  }[];
  issues: { id: string; kind: string; label: string; message: string; at: string }[];
}
export type SyncResult = SyncCounts & { issues: number };

export function useSyncStatus(companyId: string) {
  return useQuery({
    queryKey: ['accounting-sync', companyId],
    queryFn: async () =>
      (
        await getJson<{ data: SyncStatus }>(
          `accounting/sync?${new URLSearchParams({ company_id: companyId }).toString()}`,
        )
      ).data,
  });
}

/** "Sent 2 invoices and 1 payment, brought 1 invoice." in plain words. */
export function syncSummary(r: SyncResult, name: string): string {
  const n = (count: number, one: string) => `${count} ${one}${count === 1 ? '' : 's'}`;
  const parts: string[] = [];
  const sent = [
    r.sent_invoices ? n(r.sent_invoices, 'invoice') : '',
    r.sent_payments ? n(r.sent_payments, 'payment') : '',
  ].filter(Boolean);
  const brought = [
    r.brought_invoices ? n(r.brought_invoices, 'invoice') : '',
    r.brought_payments ? n(r.brought_payments, 'payment') : '',
  ].filter(Boolean);
  if (sent.length) parts.push(`sent ${sent.join(' and ')} to ${name}`);
  if (brought.length) parts.push(`brought ${brought.join(' and ')} here`);
  if (r.matched) parts.push(`matched ${n(r.matched, 'record')} that were in both`);
  if (parts.length === 0) return 'Already in step. Nothing new either way.';
  const text = parts.join(', ');
  return `${text.charAt(0).toUpperCase()}${text.slice(1)}.${r.issues ? ` ${n(r.issues, 'thing')} need${r.issues === 1 ? 's' : ''} a look.` : ''}`;
}

/* Moving over and side by side (Sprint 36C, ADR-0101). */

export interface OpeningProposal {
  as_at: string;
  source: string;
  rows: {
    code: string;
    name: string;
    amount_minor: number;
    account_id: string | null;
    matched_by: 'code' | 'name' | null;
    folds: boolean;
  }[];
  debits_minor: number;
  credits_minor: number;
  unmatched: number;
}
export interface SideBySide {
  month: string;
  from: string;
  to: string;
  here: { count: number; total_minor: number };
  there: { count: number; total_minor: number };
  matched: number;
  only_here: { number: string; date: string; total_minor: number }[];
  only_there: { number: string; date: string; total_minor: number }[];
  different: { number: string; here_minor: number; there_minor: number }[];
  in_step: boolean;
}

/* Payroll from elsewhere (Sprint 38D, ADR-0108). */

export interface PayrollJournalLine {
  side: 'debit' | 'credit';
  category: string;
  label: string;
  key: string;
  amount_minor: number;
  account_id: string;
  account: string;
  remembered: boolean;
}

export interface PayrollJournalPreview {
  date: string;
  memo: string;
  lines: PayrollJournalLine[];
  debits_minor: number;
  credits_minor: number;
  balanced: boolean;
}

export interface PayrollJournalStatus {
  simplepay: boolean;
  source: { id: string; name: string } | null;
  clients: { id: string; name: string }[];
  runs: {
    id: string;
    label: string;
    period_end: string;
    total_minor: number;
    special: boolean;
    entry_id: string | null;
  }[];
}

export function usePayrollJournals(companyId: string) {
  return useQuery({
    queryKey: ['payroll-journals', companyId],
    queryFn: async () =>
      (
        await getJson<{ data: PayrollJournalStatus }>(
          `accounting/payroll-journals?company_id=${companyId}`,
        )
      ).data,
  });
}

/* The finance dashboard (Sprint 39A, ADR-0109). */

export interface FinanceDashboard {
  as_at: string;
  cash: {
    total_minor: number;
    accounts: { name: string; balance_minor: number }[];
    months_covered: number | null;
  };
  owed_to_you: {
    total_minor: number;
    overdue_minor: number;
    over_60_minor: number;
    top: { name: string; total_minor: number; oldest_days: number }[];
  };
  you_owe: { total_minor: number; overdue_minor: number };
  sars: { payroll_minor: number; payroll_due: string; vat_minor: number };
  staff: { salaries_owed_minor: number; deductions_owed_minor: number };
  months: {
    month: string;
    label: string;
    income_minor: number;
    costs_minor: number;
    profit_minor: number;
    payroll_minor: number;
  }[];
  year: { from: string; profit_minor: number };
  issues: number;
}

export function useFinanceDashboard(companyId: string | undefined) {
  return useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['finance-dashboard', companyId],
    queryFn: async () =>
      (await getJson<{ data: FinanceDashboard }>(`accounting/dashboard?company_id=${companyId}`))
        .data,
    enabled: Boolean(companyId),
  });
}

/** R 1 250 000 → "R1.3m", R 48 000 → "R48k": short rands for chart axes. */
export function shortRands(minor: number): string {
  const r = minor / 100;
  const sign = r < 0 ? '-' : '';
  const a = Math.abs(r);
  if (a >= 1_000_000) return `${sign}R${(a / 1_000_000).toFixed(a >= 10_000_000 ? 0 : 1)}m`;
  if (a >= 1_000) return `${sign}R${Math.round(a / 1_000)}k`;
  return `${sign}R${Math.round(a)}`;
}
