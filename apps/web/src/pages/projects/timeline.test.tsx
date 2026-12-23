import { afterEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { TimelinePage } from './TimelinePage';
import type { TimelineData, TimelineJob } from '../../lib/timeline';

afterEach(() => vi.unstubAllGlobals());

const job = (over: Partial<TimelineJob>): TimelineJob => ({
  id: 'j1',
  reference: 'JOB-0001',
  title: 'Cable the office',
  status_category: 'open',
  milestone: false,
  owner: 'Thandi',
  starts_at: '2026-12-28T06:00:00Z',
  due_at: '2026-12-30T15:00:00Z',
  tasks: { total: 0, done: 0 },
  critical: true,
  slack_days: 0,
  late: false,
  baseline: null,
  slipped_days: null,
  can_edit: true,
  ...over,
});

const data = (over: Partial<TimelineData> = {}): TimelineData => ({
  project: {
    id: 'p1',
    company_id: 'c1',
    reference: 'JOB-0100',
    title: 'Office fit-out',
    baseline_saved_at: null,
    baseline_by: null,
  },
  jobs: [
    job({}),
    job({
      id: 'j2',
      reference: 'JOB-0002',
      title: 'Install Wi-Fi',
      starts_at: '2026-12-31T06:00:00Z',
      due_at: '2027-01-02T15:00:00Z',
    }),
    job({ id: 'j3', reference: 'JOB-0003', title: 'Signage', critical: false, slack_days: 8 }),
  ],
  dependencies: [{ id: 'd1', from: 'j1', to: 'j2', lag_days: 0 }],
  can_edit: true,
  ...over,
});

describe('project timeline', () => {
  it('explains the critical path and what waits for what in plain words', async () => {
    mockApi({ 'GET /jobs/p1/timeline': () => json({ data: data() }) });
    renderRoutes([at('/jobs/:jobId/timeline', <TimelinePage />)], '/jobs/p1/timeline');
    expect(await screen.findByRole('heading', { name: 'Office fit-out' })).toBeInTheDocument();
    expect(screen.getByText(/2 on the critical path \(red\)/)).toBeInTheDocument();
    expect(
      screen.getByRole('button', { name: /JOB-0003 Signage.*8 spare days/ }),
    ).toBeInTheDocument();
    expect(
      screen.getByText(/JOB-0002 Install Wi-Fi waits for JOB-0001 Cable the office/),
    ).toBeInTheDocument();
  });

  it('moves a job with the arrow keys and offers to undo the jobs that moved with it', async () => {
    const bodies: Record<string, unknown>[] = [];
    mockApi({
      'GET /jobs/p1/timeline': () => json({ data: data() }),
      'POST /jobs/j1/timeline/move': async (r) => {
        bodies.push((await r.json()) as Record<string, unknown>);
        return json({
          data: {
            moved: [
              {
                id: 'j1',
                reference: 'JOB-0001',
                from: { starts_at: '2026-12-28T06:00:00Z', due_at: '2026-12-30T15:00:00Z' },
                to: { starts_at: '2026-12-29T06:00:00Z', due_at: '2026-12-31T15:00:00Z' },
              },
              {
                id: 'j2',
                reference: 'JOB-0002',
                from: { starts_at: '2026-12-31T06:00:00Z', due_at: '2027-01-02T15:00:00Z' },
                to: { starts_at: '2027-01-01T06:00:00Z', due_at: '2027-01-03T15:00:00Z' },
              },
            ],
            timeline: data(),
          },
        });
      },
      'POST /jobs/j2/timeline/move': async (r) => {
        bodies.push((await r.json()) as Record<string, unknown>);
        return json({ data: { moved: [], timeline: data() } });
      },
    });
    renderRoutes([at('/jobs/:jobId/timeline', <TimelinePage />)], '/jobs/p1/timeline');
    const bar = await screen.findByRole('button', { name: /^JOB-0001 Cable the office/ });
    fireEvent.keyDown(bar, { key: 'ArrowRight' });
    expect(
      await screen.findByText(/1 job that waits for it moved later too \(JOB-0002\)/),
    ).toBeInTheDocument();
    expect(bodies[0]).toMatchObject({
      starts_at: '2026-12-29T06:00:00.000Z',
      due_at: '2026-12-31T15:00:00.000Z',
      cascade: true,
    });
    await userEvent.click(screen.getByRole('button', { name: /Undo/ }));
    await waitFor(() => expect(bodies).toHaveLength(3));
    expect(bodies[1]).toMatchObject({ starts_at: '2026-12-31T06:00:00Z', cascade: false });
    expect(bodies[2]).toMatchObject({ starts_at: '2026-12-28T06:00:00Z', cascade: false });
  });

  it('links two jobs by clicking the first then the second, and shows a loop in plain words', async () => {
    let body: Record<string, unknown> | undefined;
    mockApi({
      'GET /jobs/p1/timeline': () => json({ data: data() }),
      'POST /jobs/j1/waits-for': async (r) => {
        body = (await r.json()) as Record<string, unknown>;
        return json(
          {
            type: 'https://uwh.example/problems/loop',
            title: 'That would go round in circles',
            detail: 'JOB-0001 already waits for JOB-0002, so JOB-0002 can’t wait for it too.',
            status: 422,
          },
          422,
        );
      },
    });
    renderRoutes([at('/jobs/:jobId/timeline', <TimelinePage />)], '/jobs/p1/timeline');
    await userEvent.click(await screen.findByRole('button', { name: /Link jobs/ }));
    expect(screen.getByText('Click the job that must finish first.')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: /^JOB-0002 Install Wi-Fi/ }));
    expect(screen.getByText('Now click the job that waits for it.')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: /^JOB-0001 Cable the office/ }));
    await waitFor(() => expect(body).toEqual({ depends_on_id: 'j2' }));
    expect(await screen.findByText(/already waits for JOB-0002/)).toBeInTheDocument();
  });

  it('shows slipped days against the saved baseline, and hides editing when you can only look', async () => {
    mockApi({
      'GET /jobs/p1/timeline': () =>
        json({
          data: data({
            can_edit: false,
            project: {
              id: 'p1',
              company_id: 'c1',
              reference: 'JOB-0100',
              title: 'Office fit-out',
              baseline_saved_at: '2026-12-20T08:00:00Z',
              baseline_by: 'Muzi',
            },
            jobs: [
              job({
                can_edit: false,
                slipped_days: 3,
                baseline: { starts_at: '2026-12-25T06:00:00Z', due_at: '2026-12-27T15:00:00Z' },
              }),
            ],
            dependencies: [],
          }),
        }),
    });
    renderRoutes([at('/jobs/:jobId/timeline', <TimelinePage />)], '/jobs/p1/timeline');
    expect(await screen.findByText('+3d')).toBeInTheDocument();
    expect(screen.getByText(/baseline saved by Muzi/)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Link jobs/ })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Add a job/ })).not.toBeInTheDocument();
  });
});
