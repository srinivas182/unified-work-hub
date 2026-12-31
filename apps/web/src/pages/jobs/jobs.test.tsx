import { bucketFor, type JobTask } from '../../lib/jobs';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
const at_ = at;
import { splitMentions, toQuery } from '../../lib/jobs';
import { JobsPage } from './JobsPage';
import { JobPage } from './JobPage';

afterEach(() => vi.unstubAllGlobals());

const me = {
  user: {
    id: 'u1',
    name: 'Thandi',
    email: 't@example.com',
    phone: null,
    email_verified: true,
    two_factor_enabled: true,
  },
  workspace: { name: 'Gatsheni', host: 'g', companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }] },
  memberships: [{ company_id: 'c1', role: 'supervisor' }],
  permissions: {
    owner: false,
    group: [],
    companies: {
      c1: [
        'work.job.view',
        'work.job.create',
        'work.job.update',
        'work.job.assign',
        'work.comment.create',
        'work.comment.internal',
      ],
    },
    guest_company_ids: [],
  },
};

const job = {
  id: 'j1',
  reference: 'EKA-1',
  company_id: 'c1',
  job_type_id: 't1',
  title: 'Printer offline',
  status: 'to-do',
  status_name: 'To do',
  status_category: 'open',
  priority: 'high',
  owner: { id: 'u2', name: 'Sipho' },
  starts_at: null,
  due_at: '2026-12-20T08:00:00Z',
  overdue: true,
  closed_at: null,
  last_activity_at: null,
  archived: false,
};

const type = {
  id: 't1',
  key: 'job',
  name: 'Job',
  company_id: null,
  default_status: 'to-do',
  is_default: true,
  statuses: [
    { key: 'to-do', name: 'To do', category: 'open' },
    { key: 'in-progress', name: 'In progress', category: 'active' },
    { key: 'done', name: 'Done', category: 'done' },
  ],
};

describe('job helpers', () => {
  it('builds array filters the way Laravel reads them', () => {
    expect(toQuery({ owner: 'me', category: ['open', 'active'], watching: false })).toBe(
      'owner=me&category%5B%5D=open&category%5B%5D=active',
    );
  });

  it('shows mentions as names', () => {
    expect(splitMentions('Hi @[Sipho Dube](01a29a35-9f0e-7347-b052-1112990f5d64), thanks')).toEqual(
      [
        { text: 'Hi ' },
        { text: '@Sipho Dube', mention: '01a29a35-9f0e-7347-b052-1112990f5d64' },
        { text: ', thanks' },
      ],
    );
  });
});

describe('jobs page', () => {
  it('opens with the filters a dashboard bar or tile passed on, and clears them', async () => {
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /job-views': () => json({ data: [] }),
      'GET /jobs': () => json({ data: [job], next_cursor: null }),
    });
    renderRoutes(
      [at('/jobs', <JobsPage />)],
      '/jobs?layout=list&owner=p1&owner_name=Sipho&due=overdue',
    );
    expect(await screen.findByText(/Showing Sipho’s jobs that are late/)).toBeTruthy();
    await waitFor(() =>
      expect(seen.some((r) => r.url.includes('owner=p1') && r.url.includes('due=overdue'))).toBe(
        true,
      ),
    );
    await userEvent.click(screen.getByRole('button', { name: 'Show all' }));
    expect(screen.queryByText(/Showing Sipho/)).toBeNull();
  });

  it('lists jobs with overdue ones called out, and shows the board', async () => {
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /job-views': () => json({ data: [] }),
      'GET /jobs': () => json({ data: [job], next_cursor: null }),
      'GET /jobs/board': () =>
        json({
          data: {
            columns: [
              { key: 'open', name: 'To do', category: 'open', jobs: [job] },
              { key: 'active', name: 'In progress', category: 'active', jobs: [] },
              { key: 'done', name: 'Done', category: 'done', jobs: [] },
            ],
          },
        }),
    });
    renderRoutes([at('/jobs', <JobsPage />)], '/jobs');

    // The board comes first (Sprint 20B): cards with the owner's face and a late chip.
    const column = await screen.findByRole('region', { name: 'To do' });
    expect(await within(column).findByText('Printer offline')).toBeTruthy();
    expect(within(column).getByRole('img', { name: 'Sipho' })).toBeTruthy();
    expect(within(column).getByText(/^Late/)).toBeTruthy();

    await userEvent.click(screen.getByRole('tab', { name: 'List' }));
    const row = (await screen.findByText('Printer offline')).closest('tr') as HTMLElement;
    expect(within(row).getByText('Overdue')).toBeTruthy();
    expect(within(row).getByText('Sipho')).toBeTruthy();
  });

  it('changes several jobs at once from the list', async () => {
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /job-views': () => json({ data: [] }),
      'GET /jobs': () =>
        json({
          data: [job, { ...job, id: 'j2', reference: 'EKA-13', title: 'Router reboot' }],
          next_cursor: null,
        }),
      'PATCH /jobs/bulk': () =>
        json({
          data: {
            changed: 1,
            skipped: [{ id: 'j2', reference: 'EKA-13', reason: 'You can’t change this job.' }],
          },
        }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/jobs', <JobsPage />)], '/jobs?layout=list');
    await user.click(await screen.findByRole('checkbox', { name: 'Select all' }));
    expect(screen.getByText('2 selected')).toBeTruthy();
    await user.selectOptions(screen.getByRole('combobox', { name: 'Move to' }), 'done');
    expect(await screen.findByText(/Changed 1\. Skipped 1: EKA-13/)).toBeTruthy();
    const body = (await seen
      .find((r) => r.url.endsWith('/jobs/bulk'))!
      .clone()
      .json()) as { ids: string[]; category: string };
    expect(body).toEqual({ ids: [job.id, 'j2'], category: 'done' });
  });
});

describe('job page', () => {
  const detail = {
    ...job,
    description: 'Reception printer shows offline',
    created_by: { id: 'u1', name: 'Thandi' },
    created_at: null,
    watching: true,
    guests: [],
    can: {
      update: true,
      edit: true,
      assign: true,
      archive: false,
      share: false,
      comment: true,
      internal: true,
    },
    comments: [
      {
        id: 'c1',
        author: { id: 'u2', name: 'Sipho' },
        body: 'On my way',
        deleted: false,
        internal: false,
        edited: false,
        created_at: null,
      },
      {
        id: 'c2',
        author: { id: 'u1', name: 'Thandi' },
        body: 'VIP client',
        deleted: false,
        internal: true,
        edited: false,
        created_at: null,
      },
    ],
    attachments: [],
    activity: [{ type: 'created', actor: 'Thandi', data: {}, occurred_at: '2026-12-19T08:00:00Z' }],
  };

  it('changes status and sends a comment with a picked mention', async () => {
    const seen = mockApi({
      'GET /jobs/j1': () => json({ data: detail }),
      'GET /companies/c1/job-types': () => json({ data: [type] }),
      'GET /companies/c1/assignable': () =>
        json({
          data: [
            { id: 'u2', name: 'Sipho Dube' },
            { id: 'u1', name: 'Thandi' },
          ],
        }),
      'PATCH /jobs/j1': () =>
        json({ data: { ...detail, status: 'in-progress', status_name: 'In progress' } }),
      'POST /jobs/j1/comments': () => json({ data: { id: 'c3' } }, 201),
    });
    renderRoutes([at('/jobs/:jobId', <JobPage />)], '/jobs/j1');

    expect(await screen.findByText('VIP client')).toBeTruthy();
    await waitFor(() => expect(screen.getByRole('option', { name: /In progress/ })).toBeTruthy());
    await userEvent.selectOptions(screen.getByLabelText('Status'), 'in-progress');
    await waitFor(() => expect(seen.some((r) => r.method === 'PATCH')).toBe(true));

    await userEvent.type(screen.getByLabelText('Comment'), 'Thanks @Sip');
    await userEvent.click(await screen.findByRole('button', { name: 'Sipho Dube' }));
    await userEvent.click(screen.getByRole('button', { name: 'Send' }));
    await waitFor(() => expect(seen.some((r) => r.method === 'POST')).toBe(true));
    const body = await seen
      .find((r) => r.method === 'POST')!
      .clone()
      .json();
    expect(body).toEqual({ body: 'Thanks @[Sipho Dube](u2) ', internal: false });
  });

  it('keeps empty sections as buttons, opens one into its form, and shows history as a timeline (57E)', async () => {
    const today = new Date();
    const at = (h: number) =>
      new Date(today.getFullYear(), today.getMonth(), today.getDate(), h).toISOString();
    mockApi({
      'GET /me': () =>
        json({
          data: {
            user: { id: 'u1', name: 'Thandi' },
            workspace: { companies: [{ id: 'c1', name: 'Ekasi' }] },
            memberships: [{ company_id: 'c1', role: 'company_owner' }],
            permissions: { owner: true, group: [], companies: {}, guest_company_ids: [] },
          },
        }),
      'GET /jobs/j1': () =>
        json({
          data: {
            ...detail,
            activity: [
              { type: 'priority', actor: 'Kagiso', data: {}, occurred_at: at(17) },
              ...Array.from({ length: 9 }, (_, i) => ({
                type: 'task_added',
                actor: 'Kagiso',
                data: { title: `Task ${i}` },
                occurred_at: at(9),
              })),
              { type: 'created', actor: 'Thandi', data: {}, occurred_at: '2026-12-19T08:00:00Z' },
            ],
          },
        }),
      'GET /companies/c1/job-types': () => json({ data: [type] }),
      'GET /companies/c1/assignable': () => json({ data: [] }),
      'GET /approvals': () => json({ data: [] }),
      'GET /documents': () => json({ data: [] }),
      'GET /calendar/events': () => json({ events: [] }),
      'GET /key-dates': () => json({ data: [] }),
      'GET /jobs/j1/key-dates': () => json({ data: [] }),
      'GET /jobs/j1/links': () => json({ data: [] }),
    });
    const user = userEvent.setup();
    renderRoutes([at_('/jobs/:jobId', <JobPage />)], '/jobs/j1');
    const add = await screen.findByRole('group', { name: 'Add to this job' });
    expect(within(add).getByRole('button', { name: /Ask for approval/ })).toBeInTheDocument();
    expect(screen.queryByText('No approvals on this job.')).toBeNull();
    await user.click(within(add).getByRole('button', { name: /Ask for approval/ }));
    expect(await screen.findByRole('heading', { name: 'Approvals' })).toBeInTheDocument();
    expect(within(add).queryByRole('button', { name: /Ask for approval/ })).toBeNull();

    // Details panel: labels and values side by side.
    expect(screen.getByRole('heading', { name: 'Details' })).toBeInTheDocument();
    expect(screen.getByText('Created by')).toBeInTheDocument();

    await user.click(screen.getByRole('tab', { name: /History/ }));
    expect(screen.getByText('Today')).toBeInTheDocument();
    expect(screen.getAllByText(/added a task/).length).toBeGreaterThan(0);
    expect(screen.queryByText(/created it/)).toBeNull();
    await user.click(screen.getByRole('button', { name: 'Show 3 older' }));
    expect(screen.getByText(/created it/)).toBeInTheDocument();
  });

  it('shows guests a simpler page without internal notes or team tools', async () => {
    mockApi({
      'GET /jobs/j1': () =>
        json({
          data: {
            ...detail,
            comments: [detail.comments[0]],
            can: {
              update: false,
              edit: false,
              assign: false,
              archive: false,
              share: false,
              comment: true,
              internal: false,
            },
          },
        }),
      'GET /companies/c1/job-types': () => json({ data: [type] }),
    });
    renderRoutes([at('/jobs/:jobId', <JobPage />)], '/jobs/j1');

    expect(await screen.findByText('On my way')).toBeTruthy();
    expect(screen.queryByText('VIP client')).toBeNull();
    expect(screen.queryByLabelText('Internal note (team only)')).toBeNull();
    expect(screen.queryByLabelText('Status')).toBeNull();
  });

  it('keeps a checklist: add a task for someone and tick it off', async () => {
    let tasks: JobTask[] = [
      {
        id: 't1',
        job_id: 'j1',
        title: 'Site survey',
        owner: { id: 'u2', name: 'Sipho Dube' },
        due_at: null,
        overdue: false,
        done: false,
        done_at: null,
        done_by: null,
        from_workflow: true,
      },
    ];
    const seen = mockApi({
      'GET /me': () =>
        json({
          data: {
            user: { id: 'u1', name: 'Thandi' },
            workspace: { companies: [] },
            memberships: [],
          },
        }),
      'GET /jobs/j1': () =>
        json({
          data: {
            ...detail,
            tasks,
            tasks_progress: { done: tasks.filter((t) => t.done).length, total: tasks.length },
          },
        }),
      'GET /companies/c1/job-types': () => json({ data: [type] }),
      'GET /companies/c1/assignable': () => json({ data: [{ id: 'u2', name: 'Sipho Dube' }] }),
      'PATCH /job-tasks/t1': () => {
        tasks = tasks.map((t) => ({ ...t, done: true, done_by: 'Thandi' }));
        return json({ data: tasks[0] });
      },
      'PATCH /job-tasks/t2': () => json({ data: tasks[1] }),
      'POST /jobs/j1/tasks': () => {
        tasks = [
          ...tasks,
          {
            ...tasks[0]!,
            id: 't2',
            title: 'Order access points',
            owner: { id: 'u2', name: 'Sipho Dube' },
            done: false,
            done_by: null,
            from_workflow: false,
          },
        ];
        return json({ data: tasks[1] }, 201);
      },
    });
    const user = userEvent.setup();
    renderRoutes([at('/jobs/:jobId', <JobPage />)], '/jobs/j1');
    expect(await screen.findByText('Site survey')).toBeTruthy();
    expect(screen.getByLabelText('Added by a workflow')).toBeTruthy();
    await user.click(screen.getByRole('checkbox', { name: 'Done: Site survey' }));
    expect(await screen.findByText('Done by Thandi')).toBeTruthy();
    expect(screen.getByLabelText('1 of 1 tasks done')).toBeTruthy();

    await user.type(screen.getByLabelText('New task'), 'Order access points');
    await user.selectOptions(screen.getByLabelText('For'), 'u2');
    await user.click(screen.getByRole('button', { name: 'Add' }));
    expect(await screen.findByText('Order access points')).toBeTruthy();
    const body = (await seen
      .find((r) => r.method === 'POST' && r.url.endsWith('/tasks'))!
      .clone()
      .json()) as { title: string; owner_id: string };
    expect(body).toMatchObject({ title: 'Order access points', owner_id: 'u2' });

    // A date can be added to a task that already exists (31 Dec observation).
    await user.click(screen.getByRole('button', { name: 'Add a date for “Order access points”' }));
    const dateBox = screen.getByLabelText('Due for “Order access points”');
    await user.type(dateBox, '2027-01-15T09:30');
    const patched = seen.filter((r) => r.method === 'PATCH');
    const last = (await patched[patched.length - 1]!.clone().json()) as { due_at?: string };
    expect(last.due_at).toMatch(/^2027-01-15T/);
  });
});

describe('my work', () => {
  it('puts jobs in columns by deadline', () => {
    const now = new Date('2027-03-10T10:00:00'); // a Wednesday
    expect(bucketFor('2027-03-10T08:00:00', now)).toBe('late');
    expect(bucketFor('2027-03-10T15:00:00', now)).toBe('today');
    expect(bucketFor('2027-03-13T09:00:00', now)).toBe('week');
    expect(bucketFor('2027-03-16T09:00:00', now)).toBe('later');
    expect(bucketFor(null, now)).toBe('later');
  });
});
