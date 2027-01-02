import { useQuery } from '@tanstack/react-query';
import { api, unwrap } from './api';

/** Paying for the package (Sprint 29C, ADR-0076). Amounts are in cents. */
export interface Amounts {
  subtotal: number;
  vat: number;
  total: number;
}

export interface PlanOffer {
  key: string;
  name: string;
  description: string | null;
  price_per_seat: number;
  min_seats: number;
  modules: string[];
}

export interface PlanAddon {
  key: string;
  name: string;
  description: string | null;
  pricing: 'per_person' | 'flat';
  price: number;
  module: string | null;
  /** Already in the package. */
  included: boolean;
  active: boolean;
  quantity: number;
  /** Removed: it stays until this day. */
  ends_on: string | null;
  monthly: number;
  on_sale: boolean;
}

export interface PlanSummary {
  status: 'trial' | 'active' | 'past_due' | 'cancelled' | 'none';
  paying: boolean;
  package: { key: string; name: string } | null;
  seats: number | null;
  trial_ends_on: string | null;
  monthly: Amounts | null;
  next_charge: (Amounts & { on: string; rewards_off?: number }) | null;
  pending: { package: string; seats: number; on: string } | null;
  cancel_at_period_end: boolean;
  ends_on: string | null;
  method: { kind: 'card' | 'debit_order'; label: string | null } | null;
  details: {
    email: string;
    billing_name: string;
    vat_number: string | null;
    address: string | null;
  } | null;
  owing: {
    invoice: string;
    number: string;
    total: number;
    since: string | null;
    attempts: number;
    next_attempt_on: string | null;
    failure: string | null;
  } | null;
  invoices: {
    id: string;
    number: string;
    date: string;
    period: string;
    total: number;
    status: 'paid' | 'open' | 'refunded';
    state?:
      | 'paid'
      | 'part_refunded'
      | 'refunded'
      | 'chargeback'
      | 'confirming'
      | 'not_paid'
      | 'cancelled';
    refunded?: number;
  }[];
  offers: PlanOffer[];
  methods: ('card' | 'debit_order')[];
  vat_registered: boolean;
  test_mode: boolean;
  /** Sprint 57H: add-ons on top of the package (prices in cents before VAT). */
  addons?: PlanAddon[];
  /** Sprint 30D: credit for accepted ideas and confirmed bugs, in cents before VAT. */
  rewards?: Rewards;
}

export interface Rewards {
  balance: number;
  idea: number;
  bug: number;
  lines: {
    kind: 'idea' | 'bug' | 'goodwill' | 'applied' | 'returned';
    amount: number;
    note: string | null;
    date: string;
  }[];
}

export interface PlanQuote {
  package: { key: string; name: string };
  seats: number;
  monthly: Amounts;
  today: Amounts;
  when: 'now' | 'next_charge';
  explain: string;
  next_charge_on: string | null;
}

export function usePlan() {
  return useQuery({
    throwOnError: false, // shows its own message when this fails
    queryKey: ['plan'],
    retry: false,
    queryFn: async () => unwrap(await api.GET('/subscription')).data as unknown as PlanSummary,
  });
}

/** R 1 144.25 */
export function rand(cents: number): string {
  const [whole, part] = (cents / 100).toFixed(2).split('.');
  return `R ${(whole ?? '0').replace(/\B(?=(\d{3})+(?!\d))/g, ' ')}.${part ?? '00'}`;
}

/** 10 Mar */
export function shortDate(iso: string | null | undefined): string {
  if (!iso) return '';
  const [, m, d] = iso.split('-').map(Number);
  const months = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'May',
    'Jun',
    'Jul',
    'Aug',
    'Sep',
    'Oct',
    'Nov',
    'Dec',
  ];
  return `${d ?? ''} ${months[(m ?? 1) - 1] ?? ''}`;
}
