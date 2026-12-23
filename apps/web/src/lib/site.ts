import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';

/** The construction site on a job (Sprint 27B). */
export interface Variation {
  id: string;
  number: number;
  title: string;
  description: string | null;
  amount_minor: number;
  extra_days: number;
  status: 'draft' | 'sent' | 'approved' | 'declined';
  photos: string[];
  sent_at: string | null;
  decided_at: string | null;
  decided_by: string | null;
  note: string | null;
  invoiced: boolean;
  invoice_id: string | null;
}

export interface SiteLog {
  id: string;
  log_date: string;
  weather: string | null;
  temp_c: number | null;
  crew: { user_id: string; name: string; minutes: number }[];
  deliveries: string | null;
  work_done: string | null;
  issues: string | null;
  photos: string[];
}

export interface Snag {
  id: string;
  number: number;
  title: string;
  location: string | null;
  status: 'open' | 'fixed';
  assignee: { id: string; name: string | null } | null;
  before: string | null;
  after: string | null;
  fixed_at: string | null;
}

export interface Checklist {
  id: string;
  name: string;
  items: string[];
}

export interface Inspection {
  id: string;
  checklist: string;
  failed: number;
  results: {
    item: string;
    result: 'pass' | 'fail' | 'na';
    note: string | null;
    job_id: string | null;
  }[];
  done_at: string;
}

export const weathers: { key: string; label: string; icon: string }[] = [
  { key: 'sunny', label: 'Sunny', icon: '☀️' },
  { key: 'cloudy', label: 'Cloudy', icon: '☁️' },
  { key: 'rain', label: 'Rain', icon: '🌧️' },
  { key: 'storm', label: 'Storm', icon: '⛈️' },
  { key: 'wind', label: 'Windy', icon: '💨' },
  { key: 'hot', label: 'Very hot', icon: '🥵' },
  { key: 'cold', label: 'Cold', icon: '🥶' },
];

export const variationStatus: Record<Variation['status'], { label: string; tone: string }> = {
  draft: { label: 'Not sent', tone: 'bg-slate-100 text-slate-700' },
  sent: { label: 'With the client', tone: 'bg-amber-100 text-amber-900' },
  approved: { label: 'Approved', tone: 'bg-emerald-100 text-emerald-900' },
  declined: { label: 'Declined', tone: 'bg-red-100 text-red-900' },
};

export function useSite<T>(
  jobId: string,
  part: 'variations' | 'site-logs' | 'snags' | 'inspections',
) {
  return useQuery({
    queryKey: ['site', jobId, part],
    queryFn: async () => (await getJson<{ data: T }>(`jobs/${jobId}/${part}`)).data,
  });
}

/** A WhatsApp link with the message ready to send (no template needed). */
export function whatsAppLink(message: string): string {
  return `https://wa.me/?text=${encodeURIComponent(message)}`;
}
