import type { ApiClient } from '@uwh/api-client';
import { missing, reportForm, type Card, type CardDraft } from '@/lib/field';
import {
  cardOffline,
  flush,
  outbox,
  sendReport,
  sendStep,
  useStore,
  visitsOffline,
  waitingCount,
  waitingForVisit,
  type KeyValue,
} from '@/lib/offline';

function memory(): KeyValue {
  const m = new Map<string, string>();
  return {
    getItem: async (k) => m.get(k) ?? null,
    setItem: async (k, v) => void m.set(k, v),
    removeItem: async (k) => void m.delete(k),
    getAllKeys: async () => [...m.keys()],
  };
}

const card: Card = {
  id: null,
  name: 'Service report',
  signature: 'required',
  fields: [
    { key: 'work_done', label: 'What was done', type: 'longtext', required: true },
    { key: 'pressure', label: 'Gas pressure', type: 'number', required: true },
    {
      key: 'checks',
      label: 'Checks',
      type: 'checklist',
      required: true,
      options: ['Filters', 'Drain'],
    },
    { key: 'photos', label: 'Photos of the work', type: 'photo', required: true },
  ],
};
const ready: CardDraft = {
  answers: { work_done: 'Cleaned filters', pressure: '1,5', checks: ['Filters', 'Drain'] },
  photos: [
    { field: 'photos', photo: { uri: 'file:///after.jpg', name: 'after.jpg', type: 'image/jpeg' } },
  ],
  signature: 'M10 60 L40 30',
  signed_by: 'Lerato',
};

describe('the job card on the phone', () => {
  beforeEach(() => useStore(memory()));

  it('says plainly what is still needed', () => {
    expect(missing(card, ready)).toEqual([]);
    expect(
      missing(card, {
        answers: { pressure: 'abc', checks: ['Filters'] },
        photos: [],
        signature: '',
        signed_by: '',
      }),
    ).toEqual([
      '“What was done”',
      'a number for “Gas pressure”',
      'every item in “Checks”',
      'a photo for “Photos of the work”',
      'the client’s signature and name',
    ]);
  });

  it('sends answers, photos with their question, and the sign-off; a comma decimal becomes a point', () => {
    const appended: [string, unknown][] = [];
    const real = FormData.prototype.append;
    FormData.prototype.append = function (k: string, v: unknown) {
      appended.push([k, v]);
    } as typeof real;
    reportForm('ref-1', ready);
    FormData.prototype.append = real;
    expect(appended.find(([k]) => k === 'answers')?.[1]).toBe(
      JSON.stringify({
        work_done: 'Cleaned filters',
        pressure: '1.5',
        checks: ['Filters', 'Drain'],
      }),
    );
    expect(appended.filter(([k]) => k === 'photo_fields[]').map(([, v]) => v)).toEqual(['photos']);
    expect(appended.find(([k]) => k === 'signed_by')?.[1]).toBe('Lerato');
  });

  it('keeps steps and the card in order with no signal, and sends them in that order', async () => {
    const offline = {
      POST: jest.fn(() => Promise.reject(new TypeError('Network request failed'))),
    } as unknown as ApiClient;
    expect(await sendStep(offline, 'v1', 'EKA-42', 'arrived')).toEqual({ queued: true });
    expect(await sendReport(offline, 'v1', 'EKA-42', ready)).toEqual({ queued: true });
    // Back online for a moment, but the visit still has things waiting: the step waits behind them.
    const POST = jest.fn(async () => ({ data: { data: {} }, response: { ok: true, status: 201 } }));
    expect(await sendStep({ POST } as unknown as ApiClient, 'v1', 'EKA-42', 'done')).toEqual({
      queued: true,
    });
    expect(POST).not.toHaveBeenCalled();
    expect(await waitingForVisit('v1')).toEqual({ steps: ['arrived', 'done'], report: true });

    expect(await flush({ POST } as unknown as ApiClient)).toEqual({
      sent: 3,
      refused: [],
      left: 0,
    });
    const calls = POST.mock.calls as unknown as [
      string,
      { body: { step?: string; at?: string } },
    ][];
    expect(calls.map(([path]) => path)).toEqual([
      '/visits/{visit}/step',
      '/visits/v1/report',
      '/visits/{visit}/step',
    ]);
    expect(calls[2]![1].body.step).toBe('done');
    expect(calls[0]![1].body.at).toMatch(/^\d{4}-\d{2}-\d{2}T/);
    expect(await outbox()).toEqual([]);
  });
});

describe('finishing a job with no signal (Sprint 42 done-when, on the phone)', () => {
  beforeEach(() => useStore(memory()));

  it('tells the technician why a change made offline was refused', async () => {
    const none = {
      POST: jest.fn(() => Promise.reject(new TypeError('offline'))),
    } as unknown as ApiClient;
    await sendStep(none, 'v1', 'EKA-42', 'arrived');
    const refused = {
      POST: jest.fn(async () => ({
        error: { detail: 'This visit doesn’t exist or isn’t yours.' },
        response: { ok: false, status: 404 },
      })),
    } as unknown as ApiClient;
    expect((await flush(refused)).refused).toEqual([
      '“Arrived” for EKA-42 wasn’t saved: This visit doesn’t exist or isn’t yours.',
    ]);
  });

  it('opens the day and the job card from the phone, does the whole visit, and syncs it all later', async () => {
    const visit = {
      id: 'v1',
      job: { id: 'j1', reference: 'EKA-42', title: 'Fix fibre router', status: 'Open' },
      starts_at: '2027-02-01T08:00:00+00:00',
      ends_at: '2027-02-01T09:00:00+00:00',
      minutes: 60,
      address: '12 Main Rd, Midrand',
      area: 'Midrand',
      contact_name: 'Lerato',
      contact_phone: '082 555 0101',
      notes: null,
      status: 'planned' as const,
      arrived_at: null,
      outcome: null,
      late: false,
      maps_url: null,
    };
    // In the morning, with signal: the day and its job card are kept on the phone.
    const GET = jest.fn(async (path: string) =>
      path.startsWith('/field/my-visits')
        ? { data: { data: [visit] } }
        : { data: { data: { card, report: null } } },
    );
    const online = { GET } as unknown as ApiClient;
    expect((await visitsOffline(online, '2027-02-01')).visits).toHaveLength(1);

    // On site with no signal: the day and the card still open.
    const none = {
      GET: jest.fn(() => Promise.reject(new TypeError('Network request failed'))),
      POST: jest.fn(() => Promise.reject(new TypeError('Network request failed'))),
    } as unknown as ApiClient;
    const day = await visitsOffline(none, '2027-02-01');
    expect(day).toMatchObject({ offline: true, visits: [{ id: 'v1' }] });
    expect((await cardOffline(none, 'v1')).card?.name).toBe('Service report');

    // The technician does the whole visit.
    await sendStep(none, 'v1', 'EKA-42', 'on_the_way');
    await sendStep(none, 'v1', 'EKA-42', 'arrived');
    await sendReport(none, 'v1', 'EKA-42', ready);
    await sendStep(none, 'v1', 'EKA-42', 'done');
    expect(await waitingCount()).toBe(4);

    // Back online: it all goes, in order, with the times it happened.
    const POST = jest.fn(async () => ({ data: { data: {} }, response: { ok: true, status: 201 } }));
    expect(await flush({ POST } as unknown as ApiClient)).toEqual({
      sent: 4,
      refused: [],
      left: 0,
    });
    const steps = (POST.mock.calls as unknown as [string, { body: { step?: string } }][]).map(
      ([path, o]) => (path.endsWith('/report') ? 'report' : o.body.step),
    );
    expect(steps).toEqual(['on_the_way', 'arrived', 'report', 'done']);
    expect(await waitingCount()).toBe(0);
  });
});
