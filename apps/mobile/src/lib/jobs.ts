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

/** A task inside a job: one line of its checklist (Sprint 20B). */
export interface JobTask {
  id: string;
  job_id: string;
  title: string;
  owner: { id: string; name: string | null } | null;
  due_at: string | null;
  overdue: boolean;
  done: boolean;
  done_by: string | null;
  job?: { id: string; reference: string; title: string; priority: string } | null;
}

/** Open tasks given to me, in every job I can see, soonest first. */
export async function myTasks(api: ApiClient): Promise<JobTask[]> {
  const result = await api.GET('/me/tasks').catch(() => null);
  return (result?.data as unknown as { data?: JobTask[] } | undefined)?.data ?? [];
}

export interface JobDetail extends Job {
  description: string | null;
  /** The checklist (Sprint 20B). */
  tasks?: JobTask[];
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

type JobTypes = { id: string; statuses: Status[] }[];

async function jobTypes(api: ApiClient, companyId: string): Promise<JobTypes> {
  const { data } = await api
    .GET('/companies/{company}/job-types', { params: { path: { company: companyId } } })
    .catch(() => ({ data: undefined }));
  return data ? (data as unknown as { data: JobTypes }).data : [];
}

export async function statusesFor(api: ApiClient, job: Job): Promise<Status[]> {
  return (
    (await jobTypes(api, job.company_id)).find((t) => t.id === job.job_type_id)?.statuses ?? []
  );
}

/**
 * Like statusesFor, but asks for each company's job types once, however many
 * of its jobs are saved for offline (fewer calls on a slow connection).
 */
export function statusesLookup(api: ApiClient): (job: Job) => Promise<Status[]> {
  const byCompany = new Map<string, Promise<JobTypes>>();
  return async (job) => {
    let types = byCompany.get(job.company_id);
    if (!types) {
      types = jobTypes(api, job.company_id);
      byCompany.set(job.company_id, types);
    }
    return (await types).find((t) => t.id === job.job_type_id)?.statuses ?? [];
  };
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
