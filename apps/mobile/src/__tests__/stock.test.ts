import type { ApiClient } from '@uwh/api-client';
import { flush, outbox, sendParts, useStore, type KeyValue } from '@/lib/offline';
import { findByCode, qty, search, type PlaceItem } from '@/lib/stock';

function memory(): KeyValue {
  const m = new Map<string, string>();
  return {
    getItem: async (k) => m.get(k) ?? null,
    setItem: async (k, v) => void m.set(k, v),
    removeItem: async (k) => void m.delete(k),
    getAllKeys: async () => [...m.keys()],
  };
}

const items: PlaceItem[] = [
  {
    id: 'i1',
    sku: 'CAT6-305',
    name: 'Cat6 cable, 305 m box',
    unit: 'box',
    barcode: '6001234567890',
    here_milli: 2000,
  },
  {
    id: 'i2',
    sku: 'RJ45-100',
    name: 'RJ45 plugs, bag of 100',
    unit: 'bag',
    barcode: null,
    here_milli: 16000,
  },
];

describe('parts on a job', () => {
  beforeEach(() => useStore(memory()));

  it('finds parts by a scanned barcode, a code or a name', () => {
    expect(findByCode(items, '6001234567890')?.id).toBe('i1');
    expect(findByCode(items, 'rj45-100')?.id).toBe('i2');
    expect(search(items, 'plug').map((i) => i.id)).toEqual(['i2']);
    expect(qty(2500)).toBe('2.5');
    expect(qty(16000)).toBe('16');
  });

  it('saves parts used with no signal and sends them once, with the phone’s reference', async () => {
    const offline = {
      POST: jest.fn(() => Promise.reject(new TypeError('Network request failed'))),
    } as unknown as ApiClient;
    expect(
      await sendParts(offline, 'j1', 'p2', [
        { item_id: 'i1', name: 'Cat6 cable, 305 m box', quantity_milli: 2000 },
      ]),
    ).toEqual({ queued: true });
    const waiting = await outbox();
    expect(waiting).toHaveLength(1);
    expect(waiting[0]).toMatchObject({ kind: 'parts', jobId: 'j1', locationId: 'p2' });

    const POST = jest.fn(async () => ({ data: { data: {} }, response: { ok: true, status: 201 } }));
    const online = { POST } as unknown as ApiClient;
    expect(await flush(online)).toEqual({ sent: 1, refused: [], left: 0 });
    expect(POST).toHaveBeenCalledWith('/stock/jobs/{job}/parts', {
      params: { path: { job: 'j1' } },
      body: {
        location_id: 'p2',
        client_ref: waiting[0]!.id,
        lines: [{ item_id: 'i1', quantity_milli: 2000 }],
      },
    });
  });

  it('shows what the server said when it refuses', async () => {
    const refused = {
      POST: jest.fn(async () => ({
        error: { detail: 'You can’t use parts on jobs in this company.' },
        response: { ok: false, status: 403 },
      })),
    } as unknown as ApiClient;
    expect(
      await sendParts(refused, 'j1', null, [{ item_id: 'i1', name: 'Cat6', quantity_milli: 1000 }]),
    ).toEqual({
      queued: false,
      error: 'You can’t use parts on jobs in this company.',
    });
  });
});
