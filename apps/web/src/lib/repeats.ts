import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';

/* Repeating invoices (Batch C, ADR-0171). */

export type Frequency = 'weekly' | 'monthly' | 'quarterly' | 'yearly';

export interface Repeat {
  id: string;
  company_id: string;
  source_invoice_id: string | null;
  source_number: string | null;
  client_name: string | null;
  bill_to_name: string | null;
  title: string | null;
  total_minor: number;
  frequency: Frequency;
  day_of_month: number | null;
  starts_on: string;
  ends_on: string | null;
  max_count: number | null;
  mode: 'issue' | 'draft';
  send_email: boolean;
  email_to: string | null;
  due_days: number;
  status: 'active' | 'paused' | 'stopped' | 'finished';
  next_on: string | null;
  made_count: number;
  problem: string | null;
  recent: {
    period_on: string;
    invoice_id: string | null;
    number: string | null;
    outcome: 'issued' | 'draft' | 'failed';
    note: string | null;
  }[];
  lock_version: number;
  can_manage: boolean;
}

export const frequencyWords: Record<Frequency, string> = {
  weekly: 'Every week',
  monthly: 'Every month',
  quarterly: 'Every 3 months',
  yearly: 'Every year',
};

export const repeatStatusWords: Record<Repeat['status'], string> = {
  active: 'Running',
  paused: 'Paused',
  stopped: 'Stopped',
  finished: 'Finished',
};

export function useRepeats(companyId: string | undefined) {
  return useQuery({
    queryKey: ['repeats', companyId],
    queryFn: async () =>
      (
        await getJson<{ data: { repeats: Repeat[]; can_manage: boolean } }>(
          `billing/repeats?company_id=${companyId}`,
        )
      ).data,
    enabled: Boolean(companyId),
  });
}

/** "1st", "2nd", "31st". */
export function ordinal(n: number): string {
  const rem = n % 100;
  if (rem >= 11 && rem <= 13) return `${n}th`;
  return `${n}${({ 1: 'st', 2: 'nd', 3: 'rd' } as Record<number, string>)[n % 10] ?? 'th'}`;
}

/** The plain sentence for when a repeat runs, e.g. "On the 31st of every month (the last day in shorter months)". */
export function whenWords(
  frequency: Frequency,
  startsOn: string,
  dayOfMonth: number | null,
): string {
  const start = new Date(`${startsOn}T12:00:00`);
  if (frequency === 'weekly') {
    return `Every ${start.toLocaleDateString('en-ZA', { weekday: 'long' })}`;
  }
  const day = dayOfMonth ?? Number(startsOn.slice(8, 10));
  const short = day >= 29 ? ' (the last day in shorter months)' : '';
  if (frequency === 'yearly') {
    return `On ${day} ${start.toLocaleDateString('en-ZA', { month: 'long' })} every year${short}`;
  }
  return `On the ${ordinal(day)} of every ${frequency === 'monthly' ? 'month' : 'third month'}${short}`;
}
