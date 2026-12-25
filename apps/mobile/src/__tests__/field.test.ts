import type { ApiClient } from '@uwh/api-client';
import { missing, reportForm, type Card, type CardDraft } from '@/lib/field';
import {
  flush,
  outbox,
  sendReport,
  sendStep,
  useStore,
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
