import type { ApiClient } from '@uwh/api-client';
import { mySchedule } from '@/lib/schedule';

describe('my schedule on the phone', () => {
  it('merges visits and deadlines in time order, without colleagues’ busy blocks', async () => {
    const GET = jest.fn(async () => ({
      data: {
        events: [
          {
            id: 'e1',
            kind: 'site_visit',
            title: 'EKA-1: Server room',
            starts_at: '2026-12-23T09:00:00Z',
            location: 'Soweto',
            job_id: 'j1',
          },
          {
            id: 'e2',
            kind: 'busy',
            title: 'Busy',
            starts_at: '2026-12-23T07:00:00Z',
            location: null,
            job_id: null,
          },
        ],
        deadlines: [
          { id: 'j2', reference: 'EKA-2', title: 'Router', due_at: '2026-12-22T15:00:00Z' },
        ],
      },
    }));
    const items = await mySchedule(
      { GET } as unknown as ApiClient,
      new Date('2026-12-22T08:00:00Z'),
    );
    expect(items.map((i) => i.title)).toEqual([
      'Due: EKA-2 Router',
      'Site visit: EKA-1: Server room',
    ]);
    expect(items[1]!.jobId).toBe('j1');
  });
});
