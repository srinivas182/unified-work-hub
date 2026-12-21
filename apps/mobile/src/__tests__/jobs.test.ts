import type { ApiClient } from '@uwh/api-client';
import { dueLabel, myJobs, plainMentions, setStatus, statusesFor } from '@/lib/jobs';

const job = {
  id: 'j1',
  reference: 'EKA-1',
  company_id: 'c1',
  job_type_id: 't1',
  title: 'Printer offline',
  status: 'to-do',
  status_name: 'To do',
  status_category: 'open' as const,
  priority: 'high' as const,
  owner: null,
  due_at: '2026-12-22T14:00:00Z',
  overdue: false,
};

describe('jobs on the phone', () => {
  it('asks for my unfinished jobs, soonest first', async () => {
    const GET = jest.fn(async () => ({ data: { data: [job] } }));
    const list = await myJobs({ GET } as unknown as ApiClient);
    expect(list).toHaveLength(1);
    expect(GET).toHaveBeenCalledWith('/jobs', {
      params: { query: { owner: 'me', open: true, sort: 'due' } },
    });
  });

  it('finds the statuses of the job’s own type', async () => {
    const api = {
      GET: async () => ({
        data: {
          data: [
            { id: 'other', statuses: [] },
            {
              id: 't1',
              statuses: [
                { key: 'to-do', name: 'To do', category: 'open' },
                { key: 'done', name: 'Done', category: 'done' },
              ],
            },
          ],
        },
      }),
    };
    expect((await statusesFor(api as unknown as ApiClient, job)).map((s) => s.key)).toEqual([
      'to-do',
      'done',
    ]);
  });

  it('changes status with one call', async () => {
    const PATCH = jest.fn(async () => ({ data: { data: { ...job, status: 'done' } } }));
    const updated = await setStatus({ PATCH } as unknown as ApiClient, 'j1', 'done');
    expect(updated?.status).toBe('done');
    expect(PATCH).toHaveBeenCalledWith('/jobs/{job}', {
      params: { path: { job: 'j1' } },
      body: { status: 'done' },
    });
  });

  it('shows mentions as names and deadlines in plain words', () => {
    expect(plainMentions('Thanks @[Sipho Dube](01a29a35-9f0e-7347-b052-1112990f5d64)!')).toBe(
      'Thanks @Sipho Dube!',
    );
    expect(dueLabel({ due_at: null, overdue: false })).toBe('No deadline');
    expect(
      dueLabel({ due_at: '2026-12-20T08:00:00Z', overdue: true }, new Date('2026-12-22T08:00:00Z')),
    ).toMatch(/^Overdue · /);
  });
});
