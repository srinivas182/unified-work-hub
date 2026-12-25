import type { ApiClient } from '@uwh/api-client';
import { flush, outbox, sendTrip, useStore, waitingTrips, type KeyValue } from '@/lib/offline';
import { findAsset, km, readingOf, standingWords, startReading } from '@/lib/assets';

function memory(): KeyValue {
  const m = new Map<string, string>();
  return {
    getItem: async (k) => m.get(k) ?? null,
    setItem: async (k, v) => void m.set(k, v),
    removeItem: async (k) => void m.delete(k),
    getAllKeys: async () => [...m.keys()],
  };
}

const trip = {
  trip_on: '2027-01-20',
  from_place: 'Soweto office',
  to_place: 'Midrand',
  purpose: 'business' as const,
  reason: 'Network install',
  odometer_start: 44_120,
  odometer_end: 44_530,
};

describe('equipment on the phone', () => {
  beforeEach(() => useStore(memory()));

  it('says what is coming up in plain words', () => {
    expect(km(44120, 'km')).toBe('44 120 km');
    expect(
      standingWords(
        {
          name: 'Licence disc',
          state: 'due',
          due_on: '2027-02-10',
          due_meter: null,
          left_days: 21,
          left_meter: null,
          paper: true,
        },
        null,
      ),
    ).toBe('Licence disc runs out in 21 days');
    expect(
      standingWords(
        {
          name: 'Service',
          state: 'due',
          due_on: null,
          due_meter: 45000,
          left_days: null,
          left_meter: 470,
        },
        'km',
      ),
    ).toBe('Service at 45 000 km (470 to go)');
    expect(readingOf('44 530')).toBe(44530);
    expect(readingOf('44.5k')).toBeNull();
  });

  it('keeps trips with no signal, carries the odometer on, and sends each once', async () => {
    const offline = {
      POST: jest.fn(() => Promise.reject(new TypeError('Network request failed'))),
    } as unknown as ApiClient;
    expect(await sendTrip(offline, 'a2', 'Toyota Hilux', trip)).toEqual({ queued: true });
    expect(
      await sendTrip(offline, 'a2', 'Toyota Hilux', {
        ...trip,
        odometer_start: 44_530,
        odometer_end: 44_600,
      }),
    ).toEqual({ queued: true });
    // The next trip starts where the last waiting one ended, not at the old odometer.
    expect(startReading(44_120, await waitingTrips('a2'))).toBe(44_600);

    const waiting = await outbox();
    const POST = jest.fn(async () => ({ data: { data: {} }, response: { ok: true, status: 201 } }));
    expect(await flush({ POST } as unknown as ApiClient)).toEqual({
      sent: 2,
      refused: [],
      left: 0,
    });
    expect(POST).toHaveBeenNthCalledWith(1, '/assets/{asset}/trips', {
      params: { path: { asset: 'a2' } },
      body: { ...trip, client_ref: waiting[0]!.id },
    });
  });

  it('reports a refused trip by where it went', async () => {
    const offline = {
      POST: jest.fn(() => Promise.reject(new TypeError('offline'))),
    } as unknown as ApiClient;
    await sendTrip(offline, 'a2', 'Toyota Hilux', trip);
    const refused = {
      POST: jest.fn(async () => ({
        error: { detail: 'No.' },
        response: { ok: false, status: 422 },
      })),
    } as unknown as ApiClient;
    expect(await flush(refused)).toEqual({
      sent: 0,
      refused: ['The trip to Midrand in Toyota Hilux wasn’t saved.'],
      left: 0,
    });
  });

  it('opens an asset from a scanned label, or says why not', async () => {
    const api = {
      GET: jest.fn(async (_p: string, o: { params: { query: { code: string } } }) =>
        o.params.query.code.includes('0190')
          ? { data: { data: { id: 'a2' } } }
          : { error: { detail: 'Nothing here matches that label.' } },
      ),
    } as unknown as ApiClient;
    expect(
      await findAsset(api, 'https://ekasi.uwh.app/assets/0190aaaa-0000-7000-8000-000000000002'),
    ).toEqual({ id: 'a2' });
    expect(await findAsset(api, 'A-9999')).toEqual({ error: 'Nothing here matches that label.' });
  });
});
