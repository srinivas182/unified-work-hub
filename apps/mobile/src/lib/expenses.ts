import { memberCompanyIds } from './modules';
import type { ApiClient } from '@uwh/api-client';

/* Expense claims on the phone (Sprint 43C, ADR-0123). */

export type ClaimStatus = 'submitted' | 'approved' | 'declined' | 'paid' | 'withdrawn';

export interface MyClaim {
  id: string;
  kind: 'spend' | 'km';
  spent_on: string;
  merchant: string | null;
  category_label: string;
  km: number | null;
  amount_minor: number;
  status: ClaimStatus;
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
  suggestion: Suggestion | null;
}

export interface Settings {
  km_rate_minor: number;
  categories: { key: string; label: string; vat: boolean }[];
}

export const statusWords: Record<ClaimStatus, string> = {
  submitted: 'Waiting for approval',
  approved: 'Approved, to be paid',
  declined: 'Not approved',
  paid: 'Paid back',
  withdrawn: 'Taken back',
};

interface MeBody {
  data?: {
    workspace?: { companies?: { id: string; name: string }[] };
    modules_off?: Record<string, string[]>;
    permissions?: { owner: boolean; group: string[]; companies: Record<string, string[]> };
  };
}

/**
 * The first company the person works in where a module (Expenses by default)
 * is on. Sprint 53G: it used to check Expenses whatever module was asked, and
 * looked at every company in the group, so a shop assistant's Checks screen
 * asked another company for its checks.
 */
export async function expenseCompany(
  api: ApiClient,
  module = 'expenses',
): Promise<{ id: string; name: string } | null> {
  const { data } = await api.GET('/me').catch(() => ({ data: undefined }));
  const me = (data as unknown as MeBody | undefined)?.data;
  const member = memberCompanyIds(me);
  return (
    (me?.workspace?.companies ?? []).find(
      (c) =>
        (!member || member.includes(c.id)) && !(me?.modules_off?.[c.id] ?? []).includes(module),
    ) ?? null
  );
}

export async function myClaims(api: ApiClient, companyId: string): Promise<MyClaim[]> {
  const { data } = await api
    .GET('/expenses', { params: { query: { company_id: companyId, scope: 'mine' } } } as never)
    .catch(() => ({ data: undefined }));
  return (data as unknown as { claims?: MyClaim[] } | undefined)?.claims ?? [];
}

export async function settings(api: ApiClient, companyId: string): Promise<Settings | null> {
  const { data } = await api
    .GET('/expenses/settings', { params: { query: { company_id: companyId } } } as never)
    .catch(() => ({ data: undefined }));
  return (data as unknown as { data?: Settings } | undefined)?.data ?? null;
}

/** Sends the photo of the slip; it comes back read when reading is on. */
export async function sendReceipt(
  api: ApiClient,
  companyId: string,
  photo: { uri: string; mimeType?: string | null; fileName?: string | null },
): Promise<Receipt | null> {
  const form = new FormData();
  form.append('company_id', companyId);
  form.append('file', {
    uri: photo.uri,
    name: photo.fileName ?? 'slip.jpg',
    type: photo.mimeType ?? 'image/jpeg',
  } as unknown as Blob);
  const { data } = await api
    .POST('/expenses/receipts', {
      body: form as never,
      bodySerializer: (b: unknown) => b as FormData,
    } as never)
    .catch(() => ({ data: undefined }));
  return (data as unknown as { data?: Receipt } | undefined)?.data ?? null;
}

export type ClaimResult = { ok: true } | { ok: false; duplicate: boolean; message: string };

export async function claim(api: ApiClient, body: Record<string, unknown>): Promise<ClaimResult> {
  const result = await api.POST('/expenses', { body: body as never });
  if (result.response.ok) return { ok: true };
  const problem = result.error as
    { detail?: string; errors?: Record<string, string[]> } | undefined;
  const first = problem?.errors ? Object.values(problem.errors)[0]?.[0] : undefined;
  return {
    ok: false,
    duplicate: result.response.status === 409,
    message: first ?? problem?.detail ?? 'That didn’t work. Please try again.',
  };
}

/** VAT inside a VAT-inclusive amount at 15%. */
export function vatIn(minor: number): number {
  return Math.round((minor * 15) / 115);
}

/** Kilometres at a rate per kilometre, to the cent. */
export function kmAmount(km: number, rateMinor: number): number {
  return Math.round((Math.round(km * 10) * rateMinor) / 10);
}

export function claimWhat(c: Pick<MyClaim, 'kind' | 'km' | 'category_label' | 'merchant'>): string {
  if (c.kind === 'km') return `${(c.km ?? 0).toFixed(1)} km in own car`;
  return c.merchant ? `${c.category_label} at ${c.merchant}` : c.category_label;
}
