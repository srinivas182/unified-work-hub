import type { ApiClient } from '@uwh/api-client';

/** A job as the phone shows it (GET /jobs, GET /jobs/{id}). */
export interface Job {
  id: string;
  reference: string;
  company_id: string;
  job_type_id: string;
  title: string;
  status: string;
  status_name: string;
  status_category: 'open' | 'active' | 'done' | 'cancelled';
  priority: 'low' | 'normal' | 'high' | 'urgent';
  owner: { id: string; name: string | null } | null;
  due_at: string | null;
  overdue: boolean;
}

export interface JobDetail extends Job {
  description: string | null;
  can: { update: boolean; comment: boolean; internal: boolean };
  comments: {
    id: string;
    author: { name: string | null };
    body: string | null;
    deleted: boolean;
    internal: boolean;
    created_at: string | null;
  }[];
}

export interface Status {
  key: string;
  name: string;
  category: Job['status_category'];
}

/** "My work": jobs I own that aren't finished, soonest deadline first. */
export async function myJobs(api: ApiClient): Promise<Job[]> {
  const { data } = await api
    .GET('/jobs', { params: { query: { owner: 'me', open: true, sort: 'due' } as never } })
    .catch(() => ({ data: undefined }));
  return data ? (data as unknown as { data: Job[] }).data : [];
}

export async function jobDetail(api: ApiClient, id: string): Promise<JobDetail | null> {
  const { data } = await api
    .GET('/jobs/{job}', { params: { path: { job: id } } })
    .catch(() => ({ data: undefined }));
  return data ? (data as unknown as { data: JobDetail }).data : null;
}

export async function statusesFor(api: ApiClient, job: Job): Promise<Status[]> {
  const { data } = await api
    .GET('/companies/{company}/job-types', { params: { path: { company: job.company_id } } })
    .catch(() => ({ data: undefined }));
  const types = data
    ? (data as unknown as { data: { id: string; statuses: Status[] }[] }).data
    : [];
  return types.find((t) => t.id === job.job_type_id)?.statuses ?? [];
}

export async function setStatus(
  api: ApiClient,
  id: string,
  status: string,
): Promise<JobDetail | null> {
  const { data } = await api.PATCH('/jobs/{job}', {
    params: { path: { job: id } },
    body: { status } as never,
  });
  return data ? (data as unknown as { data: JobDetail }).data : null;
}

export async function addComment(api: ApiClient, id: string, body: string): Promise<boolean> {
  const { error } = await api.POST('/jobs/{job}/comments', {
    params: { path: { job: id } },
    body: { body, internal: false },
  });
  return error === undefined;
}

/** Mentions read as names on the phone. */
export function plainMentions(body: string): string {
  return body.replace(/@\[([^\]\n]{1,120})\]\([0-9a-f-]{36}\)/gi, '@$1');
}

export function dueLabel(job: Pick<Job, 'due_at' | 'overdue'>, now: Date = new Date()): string {
  if (!job.due_at) return 'No deadline';
  const due = new Date(job.due_at);
  const day =
    due.toDateString() === now.toDateString()
      ? 'Today'
      : due.toLocaleDateString('en-ZA', { day: 'numeric', month: 'short' });
  const time = due.toLocaleTimeString('en-ZA', { hour: '2-digit', minute: '2-digit' });
  return `${job.overdue ? 'Overdue · ' : ''}${day} ${time}`;
}
