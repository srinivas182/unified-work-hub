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
