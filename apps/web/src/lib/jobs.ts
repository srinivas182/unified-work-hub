import { useQuery } from '@tanstack/react-query';
import { api, unwrap } from './api';

export type Category = 'open' | 'active' | 'done' | 'cancelled';
export type Priority = 'low' | 'normal' | 'high' | 'urgent';

export interface JobSummary {
  id: string;
  reference: string;
  company_id: string;
  job_type_id: string;
  title: string;
  status: string;
  status_name: string;
  status_category: Category;
  priority: Priority;
  owner: { id: string; name: string | null } | null;
  starts_at: string | null;
  due_at: string | null;
  overdue: boolean;
  closed_at: string | null;
  last_activity_at: string | null;
  archived: boolean;
  /** Checklist progress (Sprint 20B); null when not loaded. */
  tasks_progress?: { done: number; total: number } | null;
}

/** A task inside a job: one line of its checklist (Sprint 20B). */
export interface JobTask {
  id: string;
  job_id: string;
  title: string;
  owner: { id: string; name: string | null } | null;
  due_at: string | null;
  overdue: boolean;
  done: boolean;
  done_at: string | null;
  done_by: string | null;
  from_workflow: boolean;
  job?: {
    id: string;
    reference: string;
    title: string;
    company_id: string;
    priority: Priority;
  } | null;
}

/** "Late 2 days", "Today 14:00", "Tomorrow", "Fri 14 Mar": a deadline in a few words. */
export function dueWords(
  iso: string | null,
  now = new Date(),
): { text: string; tone: 'late' | 'soon' | 'later' | 'none' } {
  if (!iso) return { text: 'No deadline', tone: 'none' };
  const due = new Date(iso);
  const day = (d: Date) => new Date(d.getFullYear(), d.getMonth(), d.getDate()).getTime();
  const days = Math.round((day(due) - day(now)) / 86_400_000);
  const time = due.toLocaleTimeString('en-ZA', { hour: '2-digit', minute: '2-digit' });
  if (due.getTime() < now.getTime()) {
    const late = Math.max(1, Math.round((now.getTime() - due.getTime()) / 3_600_000));
    return { text: late < 24 ? `Late ${late} h` : `Late ${Math.round(late / 24)} d`, tone: 'late' };
  }
  if (days === 0) return { text: `Today ${time}`, tone: 'soon' };
  if (days === 1) return { text: `Tomorrow ${time}`, tone: 'soon' };
  return {
    text: due.toLocaleDateString('en-ZA', { weekday: 'short', day: 'numeric', month: 'short' }),
    tone: 'later',
  };
}

export interface JobDetail extends JobSummary {
  description: string | null;
  created_by: { id: string; name: string | null } | null;
  created_at: string | null;
  watching: boolean;
  /** Where the job came from, e.g. an email in the inbox. */
  source: { module: string; id: string; label: string | null } | null;
  guests: { id: string; name: string }[];
  /** The checklist (Sprint 20B). */
  tasks?: JobTask[];
  /** Sprint 24A: the project it's in, or how many jobs it holds. */
  project?: { id: string; reference: string; title: string } | null;
  project_jobs?: number;
  milestone?: boolean;
  can: {
    update: boolean;
    /** Title, description, priority (never guests). */
    edit: boolean;
    assign: boolean;
    archive: boolean;
    share: boolean;
    comment: boolean;
    internal: boolean;
    /** Send a work order to another company in the group. */
    order?: boolean;
    /** Move the job to another company in the group. */
    transfer?: boolean;
  };
  comments: {
    id: string;
    author: { id: string | null; name: string | null };
    body: string | null;
    deleted: boolean;
    internal: boolean;
    edited: boolean;
    created_at: string | null;
  }[];
  attachments: {
    id: string;
    name: string;
    mime: string;
    size: number;
    internal: boolean;
    uploaded_by: string | null;
    created_at: string | null;
  }[];
  activity: {
    type: string;
    actor: string | null;
    data: Record<string, unknown>;
    occurred_at: string;
  }[];
}

export interface JobType {
  id: string;
  key: string;
  name: string;
  company_id: string | null;
  statuses: { key: string; name: string; category: Category }[];
  default_status: string;
  is_default: boolean;
  fields?: CustomField[];
}

export type CustomFieldType =
  'text' | 'long_text' | 'number' | 'money' | 'date' | 'select' | 'checkbox' | 'phone' | 'email';

export interface CustomField {
  key: string;
  label: string;
  type: CustomFieldType;
  required: boolean;
  options?: string[];
  help?: string;
}

export const fieldTypeLabel: Record<CustomFieldType, string> = {
  text: 'Short text',
  long_text: 'Long text',
  number: 'Number',
  money: 'Amount (rand)',
  date: 'Date',
  select: 'Choice',
  checkbox: 'Yes / no',
  phone: 'Phone number',
  email: 'Email address',
};

export interface SavedView {
  id: string;
  name: string;
  layout: 'list' | 'board' | 'timeline';
  filters: Filters;
  scope: 'me' | 'company' | 'group';
  company_id: string | null;
}

export interface Filters {
  company_id?: string;
  type?: string;
  category?: Category[];
  priority?: Priority[];
  owner?: string;
  due?: 'overdue' | 'today' | 'week';
  watching?: boolean;
  q?: string;
}

export const priorityLabel: Record<Priority, string> = {
  low: 'Low',
  normal: 'Normal',
  high: 'High',
  urgent: 'Urgent',
};
export const categoryLabel: Record<Category, string> = {
  open: 'To do',
  active: 'In progress',
  done: 'Done',
  cancelled: 'Cancelled',
};

/** Query parameters as the API expects them (arrays as key[]). */
export function toQuery(filters: Filters, extra: Record<string, string> = {}): string {
  const params = new URLSearchParams(extra);
  for (const [key, value] of Object.entries(filters)) {
    if (value === undefined || value === '' || value === false) continue;
    if (Array.isArray(value)) value.forEach((v) => params.append(`${key}[]`, v));
    else params.set(key, value === true ? '1' : String(value));
  }
  return params.toString();
}

/** Untyped GET for query-string-heavy endpoints, through the same client. */
export async function getJson<T>(path: string): Promise<T> {
  const origin: string = import.meta.env.VITE_API_URL ?? globalThis.location?.origin ?? '';
  const response = await fetch(`${origin}/api/v1/${path}`, {
    credentials: 'include',
    headers: { Accept: 'application/json' },
  });
  if (!response.ok) throw await response.json().catch(() => ({ status: response.status }));
  return (await response.json()) as T;
}

export function useJobTypes(companyId: string | undefined) {
  return useQuery({
    queryKey: ['job-types', companyId],
    queryFn: async () =>
      (
        unwrap(
          await api.GET('/companies/{company}/job-types', {
            params: { path: { company: companyId ?? '' } },
          }),
        ) as unknown as { data: JobType[] }
      ).data,
    enabled: Boolean(companyId),
    staleTime: 60_000,
  });
}

export function useAssignable(companyId: string | undefined) {
  const people = useQuery({
    queryKey: ['assignable', companyId],
    queryFn: async () =>
      (
        unwrap(
          await api.GET('/companies/{company}/assignable', {
            params: { path: { company: companyId ?? '' } },
          }),
        ) as unknown as { data: { id: string; name: string }[] }
      ).data,
    enabled: Boolean(companyId),
    staleTime: 60_000,
    retry: false,
  });
  // Who's away on leave in the next few weeks (Sprint 26B), so the list says so.
  const away = useQuery({
    queryKey: ['away', companyId],
    queryFn: async () => {
      const today = new Date();
      const later = new Date(today.getTime() + 28 * 86_400_000);
      const iso = (d: Date) => d.toISOString().slice(0, 10);
      return (
        await getJson<{ data: Record<string, { until: string; back: string }> }>(
          `leave/away?company_id=${companyId}&from=${iso(today)}&to=${iso(later)}`,
        )
      ).data;
    },
    enabled: Boolean(companyId),
    staleTime: 60_000,
    retry: false,
  });
  const data = people.data?.map((p) => {
    const a = away.data?.[p.id];
    return a ? { ...p, name: `${p.name} (away, back ${awayLabel(a.back)})`, away: a } : p;
  });
  return { ...people, data };
}

function awayLabel(iso: string): string {
  const d = new Date(`${iso}T12:00:00`);
  return `${d.toLocaleDateString('en-ZA', { weekday: 'short' }).replace(/[,.]/g, '')} ${d.getDate()} ${d.toLocaleDateString('en-ZA', { month: 'short' }).replace(/\./g, '')}`;
}

/** Mentions are stored as "@[Name](user-id)"; this turns them into plain text segments for display. */
export function splitMentions(body: string): { text: string; mention?: string }[] {
  const parts: { text: string; mention?: string }[] = [];
  const re = /@\[([^\]\n]{1,120})\]\(([0-9a-f-]{36})\)/gi;
  let last = 0;
  for (const m of body.matchAll(re)) {
    if (m.index > last) parts.push({ text: body.slice(last, m.index) });
    parts.push({ text: `@${m[1]}`, mention: m[2] });
    last = m.index + m[0].length;
  }
  if (last < body.length) parts.push({ text: body.slice(last) });
  return parts;
}

export function formatDue(iso: string | null): string {
  if (!iso) return 'No deadline';
  return new Date(iso).toLocaleString('en-ZA', {
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
  });
}

/** The company's own word for jobs (Sprint 4 wording). */
export function term(
  wording: Record<string, string> | undefined,
  key: 'job.singular' | 'job.plural',
): string {
  return wording?.[key] ?? (key === 'job.plural' ? 'jobs' : 'job');
}

/** Our own wording in a sentence (Sprint 53G): "Open jobs" → "Open tickets" for an IT company. */
export function sayJobs(text: string, wording: Record<string, string> | undefined): string {
  // One pass, so a word like "job cards" isn't reworded twice.
  return text.replace(/\bjob(s?)\b/gi, (m: string, s: string) => {
    const own = term(wording, s ? 'job.plural' : 'job.singular');
    return m[0] === m[0]!.toUpperCase() ? capitalise(own) : own;
  });
}

export function capitalise(text: string): string {
  return text.charAt(0).toUpperCase() + text.slice(1);
}

/** A job in another company linked to this one: the other half of a split request, or a work order. */
export interface LinkedJob {
  id: string;
  kind: 'split' | 'work_order';
  direction: 'in' | 'out';
  reference: string;
  title: string;
  company_id: string;
  company: string | null;
  status: string;
  status_category: string;
  owner: string | null;
  due_at: string | null;
  closed_at: string | null;
  /** Only when you may open it. */
  url: string | null;
}

export type Bucket = 'late' | 'today' | 'week' | 'later';

/** Which column a deadline falls in, from now. */
export function bucketFor(iso: string | null, now = new Date()): Bucket {
  if (!iso) return 'later';
  const due = new Date(iso);
  if (due.getTime() < now.getTime()) return 'late';
  const endOfDay = new Date(now.getFullYear(), now.getMonth(), now.getDate(), 23, 59, 59);
  if (due <= endOfDay) return 'today';
  const endOfWeek = new Date(endOfDay.getTime() + (7 - ((now.getDay() + 6) % 7) - 1) * 86_400_000);
  return due <= endOfWeek ? 'week' : 'later';
}
