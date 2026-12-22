import type { ApiClient } from '@uwh/api-client';
import {
  forgetOffline,
  changeStatus,
  comment,
  flush,
  myJobsOffline,
  outbox,
  savedJob,
  useStore,
  keepForOffline,
  type KeyValue,
} from '@/lib/offline';
import type { JobDetail } from '@/lib/jobs';

function memory(): KeyValue {
  const m = new Map<string, string>();
  return {
    getItem: async (k) => m.get(k) ?? null,
    setItem: async (k, v) => void m.set(k, v),
    removeItem: async (k) => void m.delete(k),
    getAllKeys: async () => [...m.keys()],
  };
}

const job: JobDetail = {
  id: 'j1',
  reference: 'EKA-1',
  company_id: 'c1',
  job_type_id: 't1',
  title: 'Router',
  status: 'to-do',
  status_name: 'To do',
  status_category: 'open',
  priority: 'normal',
  owner: null,
  due_at: null,
  overdue: false,
  description: null,
  can: { update: true, comment: true, internal: false },
  comments: [],
};
const offline = () => Promise.reject(new TypeError('Network request failed'));

describe('offline jobs', () => {
  beforeEach(() => useStore(memory()));

  it('keeps my work and job details for when there is no signal', async () => {
    const online = {
      GET: jest.fn(async (path: string) =>
        path === '/jobs' ? { data: { data: [job] } } : { data: { data: job } },
      ),
    } as unknown as ApiClient;
    expect((await myJobsOffline(online)).offline).toBe(false);
    expect(
      await keepForOffline(online, [job], async () => [
        { key: 'done', name: 'Done', category: 'done' },
      ]),
    ).toBe(1);

    const noSignal = { GET: jest.fn(offline) } as unknown as ApiClient;
    const cached = await myJobsOffline(noSignal);
    expect(cached.offline).toBe(true);
    expect(cached.jobs[0]!.reference).toBe('EKA-1');
    expect((await savedJob('j1')).statuses[0]!.name).toBe('Done');

    await forgetOffline();
    expect((await savedJob('j1')).job).toBeNull();
    expect((await myJobsOffline(noSignal)).jobs).toEqual([]);
  });

  it('queues changes made offline and sends them in order when back online', async () => {
    const noSignal = { PATCH: jest.fn(offline), POST: jest.fn(offline) } as unknown as ApiClient;
    const changed = await changeStatus(noSignal, job, {
      key: 'done',
      name: 'Done',
      category: 'done',
    });
    expect(changed).toMatchObject({ queued: true, job: { status_name: 'Done' } });
    expect((await comment(noSignal, job, 'Replaced the router')).queued).toBe(true);
    expect(await outbox()).toHaveLength(2);

    // Still offline: nothing is lost.
    expect(await flush(noSignal)).toEqual({ sent: 0, refused: [], left: 2 });

    const calls: string[] = [];
    const online = {
      PATCH: jest.fn(
        async () => (
          calls.push('status'),
          { data: { data: job }, response: { ok: true, status: 200 } }
        ),
      ),
      POST: jest.fn(
        async (_p: string, opts: { body: { client_ref: string } }) => (
          calls.push(`comment:${opts.body.client_ref.length}`),
          { data: {}, response: { ok: true, status: 201 } }
        ),
      ),
    } as unknown as ApiClient;
    expect(await flush(online)).toEqual({ sent: 2, refused: [], left: 0 });
    expect(calls).toEqual(['status', 'comment:36']);
    expect(await outbox()).toEqual([]);
  });

  it('drops what the server refuses, and tells the person', async () => {
    const noSignal = { PATCH: jest.fn(offline) } as unknown as ApiClient;
    await changeStatus(noSignal, job, { key: 'done', name: 'Done', category: 'done' });
    const refusing = {
      PATCH: jest.fn(async () => ({
        error: { detail: 'No' },
        response: { ok: false, status: 403 },
      })),
    } as unknown as ApiClient;
    expect(await flush(refusing)).toEqual({
      sent: 0,
      refused: ['Status “Done” wasn’t saved.'],
      left: 0,
    });
  });
});
