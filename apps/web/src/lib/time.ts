import { useQuery } from '@tanstack/react-query';
import { getJson } from './jobs';

export interface TimeJob {
  id: string;
  reference: string;
  title: string;
  /** The job is for a client (time on it is billable by default). */
  client: boolean;
  open: boolean;
}

export interface TimeEntry {
  id: string;
  job_id: string | null;
  worked_on: string;
  minutes: number;
  started_at: string | null;
  ended_at: string | null;
  running: boolean;
  billable: boolean;
  note: string | null;
  source: 'timer' | 'grid' | 'phone';
}

export interface Running {
  id: string;
  company_id: string;
  job: TimeJob | null;
  started_at: string;
  elapsed_minutes: number;
  /** Running so long it's probably forgotten: ask when they stopped. */
  long: boolean;
  note: string | null;
  billable: boolean;
}

export interface WeekRow {
  job: TimeJob | null;
  billable: boolean;
  days: number[];
  total: number;
  notes: string[];
  entries: TimeEntry[];
  /** Sprint 24C: the job's (or its project's) budget health, without money. */
  budget?: { state: 'none' | 'ok' | 'amber' | 'red'; used_percent: number | null } | null;
}

export type SheetStatus = 'open' | 'submitted' | 'approved' | 'returned';

export interface Week {
  company_id: string;
  week_start: string;
  today: string;
  sheet: {
    status: SheetStatus;
    submitted_at: string | null;
    decided_at: string | null;
    approval_request_id: string | null;
  };
  rows: WeekRow[];
  totals: number[];
  total: number;
  suggested: TimeJob[];
  running: Running | null;
  locked: boolean;
}

export interface TeamWeek {
  company_id: string;
  week_start: string;
  today: string;
  people: {
    user: { id: string; name: string };
    days: number[];
    total: number;
    billable: number;
    status: SheetStatus;
    approval_request_id: string | null;
  }[];
}

export interface JobTime {
  job_id: string;
  total: number;
  billable: number;
  people: { user: { id: string; name: string }; minutes: number }[];
  everyone: boolean;
  running_here: Running | null;
  running_elsewhere: boolean;
}

export const weekKey = (companyId: string | undefined, week: string | undefined) => [
  'time-week',
  companyId,
  week ?? 'now',
];

export function useWeek(companyId: string | undefined, week: string | undefined) {
  return useQuery({
    queryKey: weekKey(companyId, week),
    enabled: Boolean(companyId),
    queryFn: async () =>
      (
        await getJson<{ data: Week }>(
          `time/week?company_id=${companyId}${week ? `&week=${week}` : ''}`,
        )
      ).data,
  });
}

export function useTeamWeek(
  companyId: string | undefined,
  week: string | undefined,
  enabled: boolean,
) {
  return useQuery({
    queryKey: ['time-team', companyId, week ?? 'now'],
    enabled: Boolean(companyId) && enabled,
    queryFn: async () =>
      (
        await getJson<{ data: TeamWeek }>(
          `time/team?company_id=${companyId}${week ? `&week=${week}` : ''}`,
        )
      ).data,
  });
}

export function useRunning(enabled = true) {
  return useQuery({
    queryKey: ['time-running'],
    enabled,
    refetchInterval: 60_000,
    queryFn: async () => (await getJson<{ data: Running | null }>('time/timer')).data,
  });
}

export function useJobTime(jobId: string | undefined, enabled: boolean) {
  return useQuery({
    queryKey: ['time-job', jobId],
    enabled: Boolean(jobId) && enabled,
    queryFn: async () => (await getJson<{ data: JobTime }>(`time/jobs/${jobId}`)).data,
  });
}

/** 90 → "1:30"; 0 → "". */
export function clock(minutes: number): string {
  if (!minutes) return '';
  return `${Math.floor(minutes / 60)}:${String(minutes % 60).padStart(2, '0')}`;
}

/** A running stopwatch: 42 → "0:42", 725 → "12:05", 3725 → "1:02:05". */
export function stopwatch(seconds: number): string {
  const s = Math.max(0, Math.floor(seconds));
  const h = Math.floor(s / 3600);
  const m = Math.floor((s % 3600) / 60);
  const ss = String(s % 60).padStart(2, '0');
  return h ? `${h}:${String(m).padStart(2, '0')}:${ss}` : `${m}:${ss}`;
}

/** 90 → "1h 30m". */
export function hours(minutes: number): string {
  const h = Math.floor(minutes / 60);
  const m = minutes % 60;
  if (!h) return `${m}m`;
  return m ? `${h}h ${m}m` : `${h}h`;
}

/**
 * Reads what people type in a cell: "1:30", "1.5", "1,5", "90m", "2h", "2h 15m", "45".
 * A bare number up to 24 is hours; above that, minutes. Returns null if it can't be read.
 */
export function parseDuration(text: string): number | null {
  const t = text.trim().toLowerCase().replace(',', '.');
  if (t === '') return 0;
  let m: RegExpMatchArray | null;
  if ((m = t.match(/^(\d{1,2}):([0-5]\d)$/))) return Number(m[1]) * 60 + Number(m[2]);
  if ((m = t.match(/^(\d+(?:\.\d+)?)\s*h(?:\s*(\d+)\s*m?)?$/)))
    return Math.round(Number(m[1]) * 60) + Number(m[2] ?? 0);
  if ((m = t.match(/^(\d+)\s*m(?:in)?$/))) return Number(m[1]);
  if ((m = t.match(/^\d+(?:\.\d+)?$/))) {
    const n = Number(t);
    return n <= 24 ? Math.round(n * 60) : Math.round(n);
  }
  return null;
}

const DAY = 86_400_000;

/** The seven dates of a week, from its Monday. */
export function weekDays(weekStart: string): string[] {
  const base = Date.parse(`${weekStart}T00:00:00Z`);
  return Array.from({ length: 7 }, (_, i) => new Date(base + i * DAY).toISOString().slice(0, 10));
}

export function shiftWeek(weekStart: string, weeks: number): string {
  return new Date(Date.parse(`${weekStart}T00:00:00Z`) + weeks * 7 * DAY)
    .toISOString()
    .slice(0, 10);
}

export function dayName(date: string, style: 'short' | 'long' = 'short'): string {
  return new Date(`${date}T00:00:00Z`).toLocaleDateString('en-ZA', {
    weekday: style,
    day: 'numeric',
    month: style === 'long' ? 'long' : 'short',
    timeZone: 'UTC',
  });
}

export const statusWords: Record<
  SheetStatus,
  { label: string; tone: 'neutral' | 'info' | 'success' | 'warning' }
> = {
  open: { label: 'Not sent yet', tone: 'neutral' },
  submitted: { label: 'Waiting for approval', tone: 'info' },
  approved: { label: 'Approved', tone: 'success' },
  returned: { label: 'Sent back: fix and send again', tone: 'warning' },
};
