import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';

export type TimelineKind =
  | 'email'
  | 'whatsapp'
  | 'job'
  | 'deal'
  | 'quote'
  | 'invoice'
  | 'note'
  | 'call'
  | 'visit'
  | 'meeting';

export interface TimelineItem {
  kind: TimelineKind;
  id: string;
  title: string;
  detail: string | null;
  at: string;
  status: string | null;
  company_id: string | null;
  link: string;
  mine: boolean;
}

export interface ClientContact {
  id: string;
  name: string;
  role: string | null;
  email: string | null;
  phone: string | null;
  is_primary: boolean;
}

export interface ClientPageData {
  client: {
    id: string;
    name: string;
    emails: string[];
    phones: string[];
    home_company_id: string | null;
    company_ids: string[];
    shared: boolean;
  };
  contacts: ClientContact[];
  timeline: TimelineItem[];
  stats: {
    open_jobs: number;
    jobs: number;
    open_conversations: number;
    last_contact_at: string | null;
  };
  can_manage: boolean;
}

export function useClientPage(id: string | undefined) {
  return useQuery({
    throwOnError: false, // the page says "not here" itself
    queryKey: ['client', id],
    queryFn: async () => (await getJson<{ data: ClientPageData }>(`clients/${id}`)).data,
    enabled: Boolean(id),
  });
}

/** "Today", "3 days ago", "5 weeks ago": how long since we last spoke to them. */
export function sinceWords(iso: string | null, now: number = Date.now()): string {
  if (!iso) return 'Never';
  const days = Math.floor((now - new Date(iso).getTime()) / 86_400_000);
  if (days <= 0) return 'Today';
  if (days === 1) return 'Yesterday';
  if (days < 14) return `${days} days ago`;
  if (days < 60) return `${Math.floor(days / 7)} weeks ago`;
  return `${Math.floor(days / 30)} months ago`;
}

/** Warm, cooling or cold, by days since the last contact. */
export function warmth(iso: string | null, now: number = Date.now()): 'warm' | 'cooling' | 'cold' {
  if (!iso) return 'cold';
  const days = (now - new Date(iso).getTime()) / 86_400_000;
  return days <= 14 ? 'warm' : days <= 45 ? 'cooling' : 'cold';
}
