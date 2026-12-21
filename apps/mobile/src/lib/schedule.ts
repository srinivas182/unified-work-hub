import type { ApiClient } from '@uwh/api-client';

export interface Entry {
  id: string;
  kind: string;
  title: string;
  starts_at: string;
  location: string | null;
  job_id: string | null;
}

export interface Item {
  id: string;
  at: string;
  title: string;
  detail: string | null;
  jobId: string | null;
}

/** The next seven days: site visits, meetings and my deadlines, in time order. */
export async function mySchedule(api: ApiClient, now: Date = new Date()): Promise<Item[]> {
  const from = new Date(now);
  from.setHours(0, 0, 0, 0);
  const to = new Date(from.getTime() + 7 * 86400_000);
  const { data } = await api
    .GET('/calendar/events', {
      params: { query: { from: from.toISOString(), to: to.toISOString() } as never },
    })
    .catch(() => ({ data: undefined }));
  if (!data) return [];
  const body = data as unknown as {
    events: Entry[];
    deadlines: { id: string; reference: string; title: string; due_at: string }[];
  };
  const items: Item[] = [
    ...body.events
      .filter((e) => e.kind !== 'busy')
      .map((e) => ({
        id: e.id,
        at: e.starts_at,
        title: e.kind === 'site_visit' ? `Site visit: ${e.title}` : e.title,
        detail: e.location,
        jobId: e.job_id,
      })),
    ...body.deadlines.map((d) => ({
      id: `due-${d.id}`,
      at: d.due_at,
      title: `Due: ${d.reference} ${d.title}`,
      detail: null,
      jobId: d.id,
    })),
  ];
  return items.sort((a, b) => a.at.localeCompare(b.at));
}
