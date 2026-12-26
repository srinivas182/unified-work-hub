import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { ImportCentrePage } from './ImportCentrePage';
import { StartingPointPage } from './StartingPointPage';

afterEach(() => vi.unstubAllGlobals());

// jsdom can't read File bytes inside a Request, so the import form is checked at the sendForm call.
const formCalls = vi.hoisted(() => [] as { path: string; save: boolean; role: string | null }[]);
vi.mock('../../lib/quotes', async (importOriginal) => {
  const real = await importOriginal<typeof import('../../lib/quotes')>();
  return {
    ...real,
    sendForm: vi.fn(async (path: string, body: FormData) => {
      const save = body.get('save') === '1';
      formCalls.push({ path, save, role: body.get('role') as string | null });
      return {
        data: {
          rows: [
            {
              row: 2,
              contact: 'thandi@ekasi.co.za',
              company: 'Ekasi iT Solutions',
              role: 'Staff',
              status: save ? 'invited' : 'ready',
              message: save ? 'Invitation emailed.' : 'Will get an invitation.',
            },
            {
              row: 3,
              contact: 'not-an-email',
              company: null,
              role: null,
              status: 'error',
              message: 'No valid email address or cell number.',
            },
          ],
          ready: 1,
          invited: save ? 1 : 0,
          errors: 1,
          saved: save,
        },
      };
    }),
  };
});

const me = (stage: string) => ({
  data: {
    user: { id: 'u1', name: 'Muzi' },
    workspace: {
      name: 'G',
      host: 'g',
      stage,
      companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }],
    },
    memberships: [],
    permissions: { owner: true, group: [], companies: {}, guest_company_ids: [] },
    modules_off: {},
  },
});

describe('Bring your data in (Sprint 48B)', () => {
  it('waits for the hosting safeguards before real lists', async () => {
    mockApi({ 'GET /me': () => json(me('setup')) });
    renderRoutes([at('/settings/import', <ImportCentrePage />)], '/settings/import');
    expect(await screen.findByRole('status')).toHaveTextContent(
      'Real lists come in once we confirm the hosting safeguards',
    );
    expect(screen.getByRole('button', { name: /Check the file/ })).toBeDisabled();
  });

  it('checks a staff list, shows every row, then invites the good ones', async () => {
    mockApi({ 'GET /me': () => json(me('ready')) });
    const user = userEvent.setup();
    renderRoutes([at('/settings/import', <ImportCentrePage />)], '/settings/import');

    await user.upload(
      await screen.findByLabelText('Spreadsheet (CSV)'),
      new File(['Email\nthandi@ekasi.co.za'], 'staff.csv', { type: 'text/csv' }),
    );
    await user.click(screen.getByRole('button', { name: /Check the file/ }));
    const results = await screen.findByRole('region', { name: 'Check results' });
    expect(within(results).getByRole('img', { name: '1 of 2 rows ready' })).toBeInTheDocument();
    expect(results).toHaveTextContent('No valid email address or cell number.');
    await user.click(screen.getByRole('button', { name: 'Import 1 row, skip the rest' }));
    expect(await screen.findByText('1 invited')).toBeInTheDocument();
    expect(formCalls).toEqual([
      { path: 'invitations/import', save: false, role: 'staff' },
      { path: 'invitations/import', save: true, role: 'staff' },
    ]);
  });
});

describe('Starting point (Sprint 48B)', () => {
  it('shows what the app measured beside the owner’s estimate, and saves new answers', async () => {
    const calls = mockApi({
      'GET /setup/baseline': () =>
        json({
          data: [
            {
              company_id: 'c1',
              company: 'Ekasi iT Solutions',
              before: {
                values: { enquiries_per_week: 35, late_percent: 30, tools: ['WhatsApp groups'] },
                taken_at: '2026-12-20T08:00:00Z',
              },
              measured: [
                {
                  values: {
                    jobs_open: 42,
                    jobs_overdue: 3,
                    jobs_created_7d: 38,
                    jobs_done_7d: 31,
                    late_percent: 12,
                    inbox_waiting_over_day: 1,
                  },
                  taken_at: '2026-12-26T08:00:00Z',
                },
              ],
            },
          ],
          questions: [
            {
              key: 'enquiries_per_week',
              label: 'New enquiries or jobs a week',
              help: '',
              unit: 'a week',
              max: 100000,
              measured: 'jobs_created_7d',
            },
            {
              key: 'late_percent',
              label: 'Jobs that finish later than promised',
              help: '',
              unit: '%',
              max: 100,
              measured: 'late_percent',
            },
          ],
          tools: ['WhatsApp groups', 'Email'],
        }),
      'PUT /setup/baseline/c1': () => json({ data: [] }),
    });
    const user = userEvent.setup();
    renderRoutes(
      [at('/settings/starting-point', <StartingPointPage />)],
      '/settings/starting-point',
    );

    expect(await screen.findByText('Open jobs')).toBeInTheDocument();
    expect(screen.getByRole('region', { name: 'Before and now' })).toHaveTextContent(
      'Jobs that finish later than promised',
    );
    await user.click(screen.getByRole('button', { name: 'Email' }));
    await user.clear(screen.getByLabelText(/Jobs that finish later/));
    await user.type(screen.getByLabelText(/Jobs that finish later/), '25');
    await user.click(screen.getByRole('button', { name: /Save starting point/ }));
    const put = calls.find((r) => r.method === 'PUT');
    const body = (await put!.clone().json()) as { values: Record<string, unknown> };
    expect(body.values).toMatchObject({ late_percent: 25, tools: ['WhatsApp groups', 'Email'] });
    expect(await screen.findByText('Saved')).toBeInTheDocument();
  });
});
