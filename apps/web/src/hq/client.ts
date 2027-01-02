import { asProblem, problemCode, type ApiProblem } from '@uwh/api-client';

/**
 * The HQ console's API (control plane, ADR-0021). HQ endpoints live only on
 * the control plane, so they aren't in the workspace OpenAPI client; this is
 * a small typed wrapper with the same cookie and CSRF handling.
 */
const origin: string = import.meta.env.VITE_API_URL ?? globalThis.location?.origin ?? '';
const SAFE = new Set(['GET', 'HEAD', 'OPTIONS']);

function xsrf(): string {
  const match = (globalThis.document?.cookie ?? '').match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
  return match?.[1] ? decodeURIComponent(match[1]) : '';
}

export async function hq<T>(method: string, path: string, body?: unknown): Promise<T> {
  if (!SAFE.has(method) && !xsrf()) {
    await fetch(`${origin}/sanctum/csrf-cookie`, { credentials: 'include' });
  }
  const response = await fetch(`${origin}/api/v1/hq/${path.replace(/^\//, '')}`, {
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
    // Signed out after 30 minutes without activity (Sprint 54A-2).
    if (response.status === 401 && problemCode(asProblem(data)) === 'hq-idle') {
      globalThis.location?.assign('/sign-in?reason=idle');
    }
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

export function isHqHost(hostname: string = window.location.hostname): boolean {
  return hostname.startsWith('hq.');
}

export interface HqStaff {
  id: string;
  name: string;
  email: string;
  role: 'owner' | 'admin' | 'support' | 'finance';
  abilities: string[];
}

export interface Subscription {
  package_id: string;
  package: string;
  version: number;
  seats: number;
  status: 'trial' | 'active' | 'cancelled';
  trial_ends_on: string | null;
  monthly_minor: number;
  currency: string;
  over_by: number;
}

export interface Customer {
  id: string;
  /** Sprint 48A: setup, ready or live. */
  stage?: 'setup' | 'ready' | 'live';
  name: string | null;
  slug: string;
  status: 'trial' | 'active' | 'suspended' | 'quarantined';
  cell: string;
  region: string;
  host: string | null;
  companies: number;
  paid_seats_used: number;
  guests: number;
  usage_reported_at: string | null;
  created_at: string | null;
  subscription: Subscription | null;
  features?: {
    key: string;
    description: string;
    enabled: boolean;
    source: 'package' | 'override' | 'default';
  }[];
}

export interface Package {
  id: string;
  key: string;
  version: number;
  name: string;
  description: string | null;
  status: 'draft' | 'published' | 'superseded' | 'retired';
  modules: string[];
  features: string[];
  price_per_seat_minor: number;
  currency: string;
  min_seats: number;
  limits?: {
    companies: number | null;
    people: number | null;
    ai_credits_per_person?: number | null;
  };
  trial_days?: number;
  guests_free: boolean;
  customers: number;
}

/** Whole currency units from minor units, e.g. 19900 ZAR → "R 199.00". */
export function money(minor: number, currency: string): string {
  return new Intl.NumberFormat('en-ZA', { style: 'currency', currency }).format(minor / 100);
}
