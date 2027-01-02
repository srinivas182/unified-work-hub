import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';
import { sendForm } from './quotes';

/* Expense claims (Sprint 43C, ADR-0123). */

export type ClaimStatus = 'submitted' | 'approved' | 'declined' | 'paid' | 'withdrawn';

export interface ClaimRow {
  id: string;
  company_id: string;
  claimant: { id: string; name: string };
  mine: boolean;
  kind: 'spend' | 'km';
  spent_on: string;
  merchant: string | null;
  category: string;
  category_label: string;
  description: string | null;
  amount_minor: number;
  vat_minor: number;
  km: number | null;
  rate_minor: number | null;
  job: { id: string; reference: string; title: string } | null;
  has_receipt: boolean;
  no_receipt_reason: string | null;
  status: ClaimStatus;
  decided_at: string | null;
  paid_on: string | null;
  paid_ref: string | null;
  created_at: string;
}

export interface ClaimDetail extends ClaimRow {
  receipt: { name: string | null; url: string; is_image: boolean } | null;
  reason: string | null;
  approval_request_id: string | null;
  can_withdraw: boolean;
  can_pay: boolean;
}

export interface ClaimList {
  claims: ClaimRow[];
  summary: {
    waiting_minor: number;
    waiting_count: number;
    to_pay_minor: number;
    to_pay_count: number;
    paid_month_minor: number;
  };
  can_see_all: boolean;
  can_pay: boolean;
}

export interface ExpenseSettings {
  km_rate_minor: number;
  receipt_over_minor: number;
  sars_km_rate_minor: number;
  can_manage: boolean;
  categories: { key: string; label: string; vat: boolean }[];
}

export interface Suggestion {
  merchant: string | null;
  spent_on: string | null;
  amount_minor: number | null;
  vat_minor: number | null;
  category: string | null;
}

export interface Receipt {
  receipt: string;
  name: string;
  is_image: boolean;
  suggestion: Suggestion | null;
}

export function useClaims(companyId: string, scope: 'mine' | 'all') {
  return useQuery({
    queryKey: ['expenses', companyId, scope],
    enabled: companyId !== '',
    retry: false,
    queryFn: () =>
      getJson<ClaimList>(`expenses?${new URLSearchParams({ company_id: companyId, scope })}`),
  });
}

export function useClaim(id: string) {
  return useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['expenses', 'one', id],
    enabled: id !== '',
    queryFn: async () => (await getJson<{ data: ClaimDetail }>(`expenses/${id}`)).data,
  });
}

export function useExpenseSettings(companyId: string) {
  return useQuery({
    queryKey: ['expenses', 'settings', companyId],
    enabled: companyId !== '',
    queryFn: async () =>
      (
        await getJson<{ data: ExpenseSettings }>(
          `expenses/settings?${new URLSearchParams({ company_id: companyId })}`,
        )
      ).data,
  });
}

/** Sends the photo of the slip; it comes back read, when reading is on. */
export async function sendReceipt(companyId: string, file: File): Promise<Receipt> {
  const body = new FormData();
  body.append('company_id', companyId);
  body.append('file', file, file.name || 'slip.jpg');
  return (await sendForm<{ data: Receipt }>('expenses/receipts', body)).data;
}

/** VAT inside a VAT-inclusive amount at 15%, to the cent. */
export function vatIn(minor: number): number {
  return Math.round((minor * 15) / 115);
}

export const statusWords: Record<ClaimStatus, { label: string; tone: string }> = {
  submitted: { label: 'Waiting for approval', tone: 'bg-amber-50 text-amber-900 ring-amber-300' },
  approved: { label: 'Approved, to be paid', tone: 'bg-sky-50 text-sky-900 ring-sky-300' },
  declined: { label: 'Not approved', tone: 'bg-red-50 text-red-800 ring-red-300' },
  paid: { label: 'Paid back', tone: 'bg-emerald-50 text-emerald-800 ring-emerald-200' },
  withdrawn: { label: 'Taken back', tone: 'bg-surface-muted text-text-muted ring-border' },
};

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

export function shortDate(ymd: string): string {
  const [y, m, d] = ymd.split('-').map(Number);
  return `${d} ${MONTHS[(m ?? 1) - 1]} ${y}`;
}

/** What it was, in a few words: "Fuel at Engen Soweto" or "42.5 km". */
export function claimWhat(
  c: Pick<ClaimRow, 'kind' | 'km' | 'category_label' | 'merchant'>,
): string {
  if (c.kind === 'km') return `${(c.km ?? 0).toFixed(1)} km in own car`;
  return c.merchant ? `${c.category_label} at ${c.merchant}` : c.category_label;
}
