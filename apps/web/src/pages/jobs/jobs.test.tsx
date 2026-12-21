import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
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

    const row = (await screen.findByText('Printer offline')).closest('tr') as HTMLElement;
    expect(within(row).getByText('Overdue')).toBeTruthy();
    expect(within(row).getByText('Sipho')).toBeTruthy();

    await userEvent.click(screen.getByRole('tab', { name: 'board' }));
    const column = await screen.findByRole('region', { name: 'To do' });
    expect(within(column).getByText('Printer offline')).toBeTruthy();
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
});
