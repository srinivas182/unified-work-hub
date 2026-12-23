import type { ApiClient } from '@uwh/api-client';

/** The running timer as the phone shows it (GET /time/timer). */
export interface Running {
  id: string;
  company_id: string;
  job: { id: string; reference: string; title: string; client: boolean } | null;
  started_at: string;
  elapsed_minutes: number;
  /** Running so long it's probably forgotten: ask when they stopped. */
  long: boolean;
  billable: boolean;
}

export interface WeekSummary {
  week_start: string;
  today: string;
  totals: number[];
  total: number;
  locked: boolean;
}

interface MeBody {
  data?: {
    workspace?: { companies?: { id: string; name: string }[] };
    permissions?: { owner?: boolean; companies?: Record<string, string[]> };
  };
}

/** Companies the signed-in person can log time in. */
export function companiesThatLog(me: MeBody['data']): { id: string; name: string }[] {
  const perms = me?.permissions?.companies ?? {};
  return (me?.workspace?.companies ?? []).filter(
    (c) =>
      me?.permissions?.owner ||
      (perms[c.id] ?? []).some((p) => p === '*' || p === 'time.entry.log'),
  );
}

export async function logCompanies(api: ApiClient): Promise<{ id: string; name: string }[]> {
  const { data } = await api.GET('/me').catch(() => ({ data: undefined }));
  return companiesThatLog((data as unknown as MeBody | undefined)?.data);
}

export async function running(api: ApiClient): Promise<Running | null> {
  const { data } = await api.GET('/time/timer' as never).catch(() => ({ data: undefined }));
  return (data as unknown as { data?: Running | null } | undefined)?.data ?? null;
}

export async function week(api: ApiClient, companyId: string): Promise<WeekSummary | null> {
  const { data } = await api
    .GET('/time/week' as never, { params: { query: { company_id: companyId } } } as never)
    .catch(() => ({ data: undefined }));
  return (data as unknown as { data?: WeekSummary } | undefined)?.data ?? null;
}

/** Starts a timer; returns an error sentence if it couldn't. */
export async function start(
  api: ApiClient,
  companyId: string,
  jobId: string | null,
): Promise<string | null> {
  const r = await api
    .POST('/time/timer/start' as never, { body: { company_id: companyId, job_id: jobId } } as never)
    .catch(() => ({ data: undefined, error: { detail: 'No connection. Try again.' } }));
  return problem(r);
}

export async function stop(api: ApiClient, endedAt: string | null): Promise<string | null> {
  const r = await api
    .POST('/time/timer/stop' as never, { body: { ended_at: endedAt } } as never)
    .catch(() => ({ data: undefined, error: { detail: 'No connection. Try again.' } }));
  return problem(r);
}

export async function addTime(
  api: ApiClient,
  companyId: string,
  jobId: string | null,
  date: string,
  minutes: number,
  note: string,
): Promise<string | null> {
  const r = await api
    .POST(
      '/time/entries' as never,
      {
        body: { company_id: companyId, job_id: jobId, date, minutes, note: note || null },
      } as never,
    )
    .catch(() => ({ data: undefined, error: { detail: 'No connection. Try again.' } }));
  return problem(r);
}

function problem(r: unknown): string | null {
  const e = (r as { error?: { detail?: string } } | undefined)?.error;
  return e ? (e.detail ?? 'That didn’t work. Try again.') : null;
}

/** 95 → "1:35". */
export function clock(minutes: number): string {
  return `${Math.floor(minutes / 60)}:${String(minutes % 60).padStart(2, '0')}`;
}

/** 95 → "1h 35m". */
export function hours(minutes: number): string {
  const h = Math.floor(minutes / 60);
  const m = minutes % 60;
  if (!h) return `${m}m`;
  return m ? `${h}h ${m}m` : `${h}h`;
}

/** Minutes since a timer started. */
export function elapsed(
  r: Pick<Running, 'started_at' | 'elapsed_minutes'>,
  now: number = Date.now(),
): number {
  return Math.max(r.elapsed_minutes, Math.floor((now - Date.parse(r.started_at)) / 60_000));
}

/** "1:30", "1.5", "90m", "2h" → minutes; null when it can't be read. */
export function parseDuration(text: string): number | null {
  const t = text.trim().toLowerCase().replace(',', '.');
  let m: RegExpMatchArray | null;
  if ((m = t.match(/^(\d{1,2}):([0-5]\d)$/))) return Number(m[1]) * 60 + Number(m[2]);
  if ((m = t.match(/^(\d+(?:\.\d+)?)\s*h(?:\s*(\d+)\s*m?)?$/)))
    return Math.round(Number(m[1]) * 60) + Number(m[2] ?? 0);
  if ((m = t.match(/^(\d+)\s*m(?:in)?$/))) return Number(m[1]);
  if (/^\d+(?:\.\d+)?$/.test(t)) {
    const n = Number(t);
    return n <= 24 ? Math.round(n * 60) : Math.round(n);
  }
  return null;
}

/** "17:00" on the day a timer started → an ISO time in South African time, or null. */
export function stoppedAt(startedAt: string, hhmm: string): string | null {
  if (!/^\d{1,2}:[0-5]\d$/.test(hhmm.trim())) return null;
  const day = new Date(Date.parse(startedAt) + 2 * 3_600_000).toISOString().slice(0, 10);
  const [h, m] = hhmm.trim().split(':');
  return new Date(`${day}T${h!.padStart(2, '0')}:${m}:00+02:00`).toISOString();
}
