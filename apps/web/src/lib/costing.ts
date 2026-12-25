import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';
import { sendJson } from './quotes';

export type CostState = 'none' | 'ok' | 'amber' | 'red';

export interface JobCost {
  job_id: string;
  jobs: number;
  budget: { minor: number | null; minutes: number | null; alert_percent: number } | null;
  state: CostState;
  used_percent: number | null;
  hours_percent: number | null;
  labour: { minutes: number; minor: number; missing_rates: boolean };
  purchases: { spent_minor: number; committed_minor: number };
  /** Parts used from stock, at cost (Sprint 40C). */
  parts?: { minor: number };
  total_minor: number;
  forecast_minor: number;
  billable: { minutes: number; minor: number; missing_rates: boolean };
  invoiced_minutes: number;
  people: { user: { id: string; name: string }; minutes: number }[];
  client: boolean;
  can: { rates: boolean; invoice: boolean };
  /** Sprint 27A: by the hour (default), a fixed fee once, or a monthly retainer. */
  billing?: {
    mode: BillingMode;
    fee_minor: number | null;
    fixed_billed: boolean;
    retainer_through: string | null;
  };
}

export type BillingMode = 'hourly' | 'fixed' | 'retainer';

export const billingWords: Record<BillingMode, string> = {
  hourly: 'By the hour',
  fixed: 'Fixed fee',
  retainer: 'Monthly retainer',
};

export interface RateRow {
  user: { id: string; name: string };
  cost_rate_minor: number | null;
  bill_rate_minor: number | null;
}

export interface Rates {
  company_id: string;
  default: { cost_rate_minor: number | null; bill_rate_minor: number | null };
  people: RateRow[];
}

export function useJobCost(jobId: string | undefined, enabled: boolean) {
  return useQuery({
    queryKey: ['job-cost', jobId],
    enabled: Boolean(jobId) && enabled,
    queryFn: async () => (await getJson<{ data: JobCost }>(`time/jobs/${jobId}/cost`)).data,
  });
}

export function useCostStates(jobIds: string[]) {
  return useQuery({
    queryKey: ['cost-states', jobIds.join(',')],
    enabled: jobIds.length > 0,
    queryFn: async () =>
      (
        await sendJson<{ data: Record<string, { state: CostState; used_percent: number | null }> }>(
          'POST',
          'time/cost-states',
          { job_ids: jobIds },
        )
      ).data,
  });
}

export function useRates(companyId: string | undefined) {
  return useQuery({
    queryKey: ['time-rates', companyId],
    enabled: Boolean(companyId),
    queryFn: async () =>
      (await getJson<{ data: Rates }>(`time/rates?company_id=${companyId}`)).data,
  });
}

export const stateWords: Record<CostState, { label: string; bar: string; chip: string }> = {
  none: { label: 'No budget', bar: 'bg-brand', chip: 'bg-slate-100 text-slate-700' },
  ok: { label: 'On budget', bar: 'bg-emerald-600', chip: 'bg-emerald-100 text-emerald-900' },
  amber: { label: 'Close to budget', bar: 'bg-amber-500', chip: 'bg-amber-100 text-amber-900' },
  red: { label: 'Over budget', bar: 'bg-red-600', chip: 'bg-red-100 text-red-900' },
};

/** R 12 500 (no cents) for budgets and summaries. */
export function rand(minor: number): string {
  return `R ${Math.round(minor / 100)
    .toString()
    .replace(/\B(?=(\d{3})+(?!\d))/g, ' ')}`;
}
