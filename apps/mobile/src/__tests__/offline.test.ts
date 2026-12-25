import type { ApiClient } from '@uwh/api-client';
import {
  forgetOffline,
  changeStatus,
  comment,
  flush,
  myJobsOffline,
  outbox,
  saveSiteLog,
  saveInspection,
  saveCheck,
  saveStopProof,
  myRunOffline,
  inspectionTemplate,
  savedJob,
  useStore,
  keepForOffline,
  tickTask,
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

describe('ticking tasks off with no signal', () => {
  it('ticks it on the phone, queues it, and sends it later', async () => {
    useStore(memory());
    const task = {
      id: 't1',
      job_id: 'j1',
      title: 'Site survey',
      owner: null,
      due_at: null,
      overdue: false,
      done: false,
      done_by: null,
    };
    const withTasks: JobDetail = { ...job, tasks: [task] };
    const offline = {
      PATCH: jest.fn(async () => {
        throw new Error('no signal');
      }),
    } as unknown as ApiClient;
    const result = await tickTask(offline, withTasks, task, true);
    expect(result.queued).toBe(true);
    expect(result.job.tasks?.[0]?.done).toBe(true);
    expect((await savedJob('j1')).job?.tasks?.[0]?.done).toBe(true);
    expect(await outbox()).toHaveLength(1);

    const PATCH = jest.fn(async () => ({ response: { ok: true, status: 200 }, data: {} }));
    expect(await flush({ PATCH } as unknown as ApiClient)).toMatchObject({ sent: 1, left: 0 });
    expect(PATCH).toHaveBeenCalledWith('/job-tasks/{task}', {
      params: { path: { task: 't1' } },
      body: { done: true },
    });
  });
});

describe('site logs without signal', () => {
  it('keeps the log with its photos and sends it once when back online', async () => {
    const mem = new Map<string, string>();
    useStore({
      getItem: async (k) => mem.get(k) ?? null,
      setItem: async (k, v) => void mem.set(k, v),
      removeItem: async (k) => void mem.delete(k),
      getAllKeys: async () => [...mem.keys()],
    });
    let online = false;
    const posted: string[] = [];
    const api = {
      POST: async (path: string, init: { body: FormData }) => {
        if (!online) throw new Error('no signal');
        posted.push(
          `${path}:${String(init.body.get('work_done'))}:${String(init.body.get('client_ref')).length}`,
        );
        return { data: { data: {} }, response: { ok: true, status: 201 } };
      },
    } as unknown as ApiClient;
    const fields = {
      weather: 'rain',
      work_done: 'Slab poured',
      deliveries: '',
      issues: '',
      log_date: '2027-01-13',
    };
    expect(
      await saveSiteLog(api, 'j1', fields, [
        { uri: 'file:///slab.jpg', name: 'slab.jpg', type: 'image/jpeg' },
      ]),
    ).toEqual({ queued: true });
    expect((await outbox())[0]).toMatchObject({
      kind: 'site_log',
      jobId: 'j1',
      photos: [{ name: 'slab.jpg' }],
    });
    online = true;
    expect(await flush(api)).toEqual({ sent: 1, refused: [], left: 0 });
    expect(posted).toEqual(['/jobs/j1/site-logs:Slab poured:36']);
  });
});

describe('inspections offline (Sprint 28A)', () => {
  it('keeps a signed inspection with its photos and sends it once with signal', async () => {
    useStore(memory());
    let online = false;
    const posted: string[] = [];
    const api = {
      POST: async (path: string, init: { body: FormData }) => {
        if (!online) throw new TypeError('Network request failed');
        posted.push(
          `${path}:${String(init.body.get('kind'))}:${String(init.body.get('tenant_name'))}`,
        );
        return { data: { data: {} }, response: { ok: true, status: 201 } };
      },
    } as unknown as ApiClient;
    const draft = {
      kind: 'ingoing' as const,
      unit: 'Unit 4, Sunset Court',
      rooms: [
        {
          name: 'Lounge',
          items: [
            {
              name: 'Walls',
              condition: 'fair',
              note: 'Mark by the door',
              photos: [{ uri: 'file:///wall.jpg', name: 'wall.jpg', type: 'image/jpeg' }],
            },
          ],
        },
      ],
      sign: true,
      tenantName: 'Zanele Dube',
    };
    expect(await saveInspection(api, 'l1', draft)).toEqual({ queued: true });
    expect((await outbox())[0]).toMatchObject({ kind: 'inspection', leaseId: 'l1' });
    online = true;
    expect(await flush(api)).toEqual({ sent: 1, refused: [], left: 0 });
    expect(posted).toEqual(['/property/leases/l1/inspections/offline:ingoing:Zanele Dube']);
  });

  it('opens a saved template when there is no signal', async () => {
    useStore(memory());
    let online = true;
    const template = {
      kind: 'outgoing',
      unit: 'Unit 4',
      lease: { id: 'l1', tenant_name: 'Zanele', tenant_phone: null },
      compared_with: 'i0',
      rooms: [],
    };
    const api = {
      GET: async () => {
        if (!online) throw new TypeError('Network request failed');
        return { data: { data: template } };
      },
    } as unknown as ApiClient;
    expect((await inspectionTemplate(api, 'l1', 'outgoing')).offline).toBe(false);
    online = false;
    expect(await inspectionTemplate(api, 'l1', 'outgoing')).toEqual({ template, offline: true });
  });
});

describe('proof at a stop offline (Sprint 28B)', () => {
  it('keeps the proof, shows the stop done, and sends it once with signal', async () => {
    useStore(memory());
    let online = false;
    const posted: string[] = [];
    const run = {
      date: '2027-03-03',
      rules: {},
      stops: [
        {
          id: 's1',
          company_id: 'c1',
          reference: 'GAT-7',
          title: 'Pallets',
          kind: 'deliver',
          address: '1 Lighthouse Rd',
          place: null,
          contact_name: null,
          contact_phone: null,
          window_from: null,
          window_to: null,
          status: 'pending',
        },
      ],
    };
    const api = {
      GET: async () => {
        if (!online) throw new TypeError('Network request failed');
        return { data: { data: run } };
      },
      POST: async (path: string, init: { body: FormData }) => {
        if (!online) throw new TypeError('Network request failed');
        posted.push(
          `${path}:${String(init.body.get('signed_by'))}:${String(init.body.get('signature'))}`,
        );
        return { data: { data: {} }, response: { ok: true, status: 200 } };
      },
    } as unknown as ApiClient;
    online = true;
    await myRunOffline(api);
    online = false;
    expect(
      await saveStopProof(api, 's1', '1 Lighthouse Rd', {
        photos: [{ uri: 'file:///door.jpg', name: 'door.jpg', type: 'image/jpeg' }],
        signature: 'M1 1 L5 5',
        signed_by: 'Zodwa',
        code: null,
        note: null,
      }),
    ).toEqual({ queued: true });
    expect((await myRunOffline(api)).run?.stops[0]?.status).toBe('done');
    online = true;
    expect(await flush(api)).toEqual({ sent: 1, refused: [], left: 0 });
    expect(posted).toEqual(['/stops/s1/done:Zodwa:M1 1 L5 5']);
  });
});

describe('compliance checks offline (Sprint 44A)', () => {
  it('keeps a check with its photo when there is no signal and sends it once, photo first', async () => {
    useStore(memory());
    const calls: string[] = [];
    let online = false;
    const api = {
      POST: async (path: string) => {
        if (!online) throw new Error('offline');
        calls.push(path);
        return path === '/compliance/photos'
          ? { response: { ok: true, status: 201 }, data: { data: { photo: 'p1.jpg' } } }
          : { response: { ok: true, status: 201 }, data: { data: { failed: 1 } } };
      },
    } as unknown as ApiClient;
    const r = await saveCheck(
      api,
      { id: 'k1', company_id: 'c1', name: 'Fridge temperatures' },
      {
        answers: {
          fridge: {
            answer: 9,
            note: 'Door open',
            photo: { uri: 'file://a.jpg', name: 'a.jpg', type: 'image/jpeg' },
          },
        },
      },
    );
    expect(r.queued).toBe(true);
    expect((await outbox())[0]).toMatchObject({ kind: 'check', label: 'Fridge temperatures' });
    online = true;
    expect(await flush(api)).toEqual({ sent: 1, refused: [], left: 0 });
    expect(calls).toEqual(['/compliance/photos', '/compliance/checklists/k1/runs']);
  });
});
