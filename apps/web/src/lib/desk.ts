import { useQuery } from '@tanstack/react-query';
import { hoursText } from './approvals';
import { getJson } from './jobs';
import type { PhotoLink } from '../components/Photos';

export interface DeskClock {
  kind: 'respond' | 'resolve';
  target_minutes: number;
  used_minutes: number;
  due_at: string | null;
  paused: boolean;
  stage: 'on_track' | 'warning' | 'over' | 'met' | 'missed';
  stopped_at: string | null;
}

export interface TicketCard {
  id: string;
  reference: string;
  title: string;
  status: string;
  open: boolean;
  priority: 'low' | 'normal' | 'high' | 'urgent';
  owner: { id: string; name: string } | null;
  client: string | null;
  requester: string | null;
  channel: 'phone' | 'email' | 'portal' | 'whatsapp' | 'staff';
  work_job_id: string | null;
  clocks: DeskClock[];
  stage: 'none' | 'on_track' | 'warning' | 'over';
  created_at: string;
}

export interface DeskBoard {
  company_id: string;
  enabled: boolean;
  can_setup: boolean;
  can_create: boolean;
  defaults: Record<string, [number, number]>;
  columns: {
    key: string;
    name: string;
    category: string;
    paused: boolean;
    tickets: TicketCard[];
  }[];
  counts: { open: number; late: number; at_risk: number; unassigned: number };
  ratings?: {
    count: number;
    good: number;
    okay: number;
    bad: number;
    happy_percent: number | null;
  };
}

export interface TicketDetail {
  job_id: string;
  ticket: {
    channel: TicketCard['channel'];
    requester: { name: string | null; email: string | null; phone: string | null };
    work_job: {
      id: string;
      reference: string;
      title: string;
      status_name: string;
      open: boolean;
    } | null;
    clocks: DeskClock[];
    can_make_job: boolean;
    messages: {
      from: 'staff' | 'client';
      author: string;
      body: string;
      via: string | null;
      at: string;
      photos?: PhotoLink[];
    }[];
    replies_via: 'email' | 'whatsapp' | null;
    rating: { value: 'good' | 'okay' | 'bad'; comment: string | null; at: string | null } | null;
  } | null;
}

export const boardKey = (companyId: string | undefined, filter: string) => [
  'desk-board',
  companyId,
  filter,
];

export function useDeskBoard(companyId: string | undefined, filter: string) {
  return useQuery({
    queryKey: boardKey(companyId, filter),
    enabled: Boolean(companyId),
    refetchInterval: 60_000,
    queryFn: async () =>
      (await getJson<{ data: DeskBoard }>(`desk/board?company_id=${companyId}&filter=${filter}`))
        .data,
  });
}

export function useTicket(jobId: string | undefined) {
  return useQuery({
    queryKey: ['desk-ticket', jobId],
    enabled: Boolean(jobId),
    queryFn: async () => (await getJson<{ data: TicketDetail }>(`desk/tickets/${jobId}`)).data,
  });
}

export const channelWords: Record<TicketCard['channel'], string> = {
  phone: 'Phone call',
  email: 'Email',
  portal: 'Client portal',
  whatsapp: 'WhatsApp',
  staff: 'Logged by staff',
};

/**
 * What a clock says right now, ticking from its due time: "Reply in 25m", "Fix: 2h over", "Paused".
 * Counts in wall time between refreshes; the server's working-time figure wins on each refresh.
 */
export function clockText(
  c: DeskClock,
  now: number = Date.now(),
): { text: string; tone: 'ok' | 'warn' | 'late' | 'paused' | 'done' } {
  const verb = c.kind === 'respond' ? 'Reply' : 'Fix';
  if (c.stopped_at)
    return { text: `${verb}: ${c.stage === 'missed' ? 'late' : 'on time'}`, tone: 'done' };
  if (c.paused) return { text: `${verb}: paused`, tone: 'paused' };
  let left = c.target_minutes - c.used_minutes;
  if (c.due_at) left = Math.round((Date.parse(c.due_at) - now) / 60_000);
  if (left <= 0 || c.stage === 'over')
    return { text: `${verb}: ${hoursText(Math.max(1, -left))} over`, tone: 'late' };
  const tone = c.stage === 'warning' ? 'warn' : 'ok';
  if (left > 480 && c.due_at) {
    const when = new Date(c.due_at).toLocaleString('en-ZA', {
      weekday: 'short',
      hour: '2-digit',
      minute: '2-digit',
      timeZone: 'Africa/Johannesburg',
    });
    return { text: `${verb} by ${when}`, tone };
  }
  return { text: `${verb} in ${hoursText(left)}`, tone };
}

/**
 * How a card's clocks look straight after it's dropped in another column, before the server's
 * figures arrive: paused while waiting on someone, stopped when fixed, running again when reopened.
 */
export function clocksAfterMove(
  clocks: DeskClock[],
  column: { category: string; paused: boolean } | undefined,
): DeskClock[] {
  if (!column) return clocks;
  const done = column.category === 'done';
  return clocks.map((c) => {
    if (c.kind === 'respond' && c.stopped_at) return c;
    if (done) {
      if (c.stopped_at) return c;
      const met = c.due_at === null || Date.parse(c.due_at) >= Date.now();
      return { ...c, stopped_at: new Date().toISOString(), stage: met ? 'met' : 'missed' };
    }
    const reopened = c.stopped_at ? { ...c, stopped_at: null, stage: 'on_track' as const } : c;
    return { ...reopened, paused: column.paused };
  });
}

export const toneClass = {
  ok: 'bg-emerald-50 text-emerald-900 border-emerald-200',
  warn: 'bg-amber-50 text-amber-900 border-amber-300',
  late: 'bg-red-50 text-red-900 border-red-300',
  paused: 'bg-slate-100 text-slate-600 border-slate-200',
  done: 'bg-slate-50 text-slate-500 border-slate-200',
};

export const ratingWords: Record<
  'good' | 'okay' | 'bad',
  { label: string; face: string; tone: string }
> = {
  good: { label: 'Good', face: '🙂', tone: 'bg-emerald-100 text-emerald-900' },
  okay: { label: 'Okay', face: '😐', tone: 'bg-amber-100 text-amber-900' },
  bad: { label: 'Not good', face: '🙁', tone: 'bg-red-100 text-red-900' },
};

export interface ClientTicket {
  id: string;
  reference: string;
  title: string;
  status: string;
  open: boolean;
  created_at: string;
  rating: 'good' | 'okay' | 'bad' | null;
  messages?: {
    from: 'staff' | 'client';
    author: string;
    body: string;
    at: string;
    photos?: PhotoLink[];
  }[];
  can_rate?: boolean;
  rating_comment?: string | null;
}
