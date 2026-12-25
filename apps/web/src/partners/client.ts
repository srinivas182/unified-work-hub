import { asProblem, type ApiProblem } from '@uwh/api-client';

/* The partner portal's API (control plane, Sprint 46A, ADR-0131). Same cookie and CSRF handling as HQ. */

const origin: string = import.meta.env.VITE_API_URL ?? globalThis.location?.origin ?? '';
const SAFE = new Set(['GET', 'HEAD', 'OPTIONS']);

function xsrf(): string {
  const match = (globalThis.document?.cookie ?? '').match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
  return match?.[1] ? decodeURIComponent(match[1]) : '';
}

export async function partnerApi<T>(method: string, path: string, body?: unknown): Promise<T> {
  if (!SAFE.has(method) && !xsrf()) {
    await fetch(`${origin}/sanctum/csrf-cookie`, { credentials: 'include' });
  }
  const response = await fetch(`${origin}/api/v1/partners/${path.replace(/^\//, '')}`, {
    method,
    credentials: 'include',
    headers: {
      Accept: 'application/json',
      ...(body === undefined ? {} : { 'Content-Type': 'application/json' }),
      ...(SAFE.has(method) ? {} : { 'X-XSRF-TOKEN': xsrf() }),
    },
    ...(body === undefined ? {} : { body: JSON.stringify(body) }),
  });
  const data: unknown =
    response.status === 204 ? undefined : await response.json().catch(() => undefined);
  if (!response.ok) {
    throw (
      asProblem(data) ??
      ({
        type: 'about:blank',
        title: 'Something went wrong',
        status: response.status,
        detail: 'Please try again.',
      } satisfies ApiProblem)
    );
  }
  return data as T;
}

export function isPartnersHost(hostname: string = window.location.hostname): boolean {
  return hostname.startsWith('partners.');
}

export interface PartnerCustomer {
  id: string;
  name: string;
  email: string | null;
  stage: 'invited' | 'trial' | 'paying';
  status: string | null;
  seats: number | null;
  invited_at: string | null;
  signed_up_at: string | null;
  first_paid_at: string | null;
  earning_until: string | null;
  earning: boolean;
  earned: number;
}

export interface PartnerOverview {
  partner: { name: string; code: string; commission_percent: number; commission_months: number };
  me: { name: string; email: string };
  link: string;
  balance: number;
  earned: number;
  paid_out: number;
  customers: PartnerCustomer[];
  ledger: {
    id: string;
    kind: 'commission' | 'payout' | 'adjustment';
    amount: number;
    note: string | null;
    customer: string | null;
    at: string;
  }[];
}

export function rand(minor: number): string {
  const sign = minor < 0 ? '-' : '';
  const cents = Math.abs(Math.round(minor));
  const whole = Math.floor(cents / 100)
    .toString()
    .replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
  return `${sign}R ${whole}.${String(cents % 100).padStart(2, '0')}`;
}
