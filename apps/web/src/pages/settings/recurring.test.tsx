import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { everyWords } from '../../lib/recurring';
import { RecurringPage } from './RecurringPage';

afterEach(() => vi.unstubAllGlobals());

const me = {
  user: { id: 'u1', name: 'Sipho' },
  workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }] },
  memberships: [],
  permissions: {
    owner: false,
    group: [],
    companies: { c1: ['work.job.create', 'work.job.assign'] },
    guest_company_ids: [],
  },
};

describe('repeating jobs', () => {
  it('says how often in plain words', () => {
    expect(everyWords(1, 'month')).toBe('Every month');
    expect(everyWords(2, 'week')).toBe('Every 2 weeks');
  });

  it('lists repeating jobs and checklists, and makes a new one as a sentence', async () => {
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /recurring-jobs': () =>
        json({
          data: [
            {
              id: 'r1',
              company_id: 'c1',
              title: 'Monthly server check',
              description: null,
              job_type_id: null,
              priority: 'high',
              owner_id: null,
              template_id: 't1',
              every: 1,
              unit: 'month',
              due_after_days: 3,
              active: true,
              next_run_at: '2027-01-05T07:00:00Z',
              last_run_at: null,
              last_job_id: null,
            },
          ],
        }),
      'GET /task-templates': () =>
        json({
          data: [
            {
              id: 't1',
              company_id: 'c1',
              name: 'Server check',
              tasks: [{ title: 'Check backups', due_days: 0 }],
            },
          ],
        }),
      'GET /companies/c1/assignable': () => json({ data: [{ id: 'p2', name: 'Thabo' }] }),
      'POST /recurring-jobs': () => json({ data: { id: 'r2' } }, 201),
    });
    const user = userEvent.setup();
    renderRoutes([at('/settings/recurring', <RecurringPage />)], '/settings/recurring');
    expect(await screen.findByText('Monthly server check')).toBeTruthy();
    expect(screen.getByText(/Every month · Ekasi iT Solutions · with “Server check”/)).toBeTruthy();
    expect(screen.getByText(/Check backups/)).toBeTruthy();

    await user.click(screen.getByRole('button', { name: /New repeating job/ }));
    await user.type(screen.getByLabelText(/What is the job/), 'Weekly round');
    await user.selectOptions(screen.getByLabelText('How often'), '1-week');
    await user.selectOptions(await screen.findByLabelText('Checklist'), 't1');
    await user.click(screen.getByRole('button', { name: 'Save' }));
    await waitFor(() => expect(seen.some((r) => r.method === 'POST')).toBe(true));
    const body = (await seen
      .find((r) => r.method === 'POST')!
      .clone()
      .json()) as Record<string, unknown>;
    expect(body).toMatchObject({
      title: 'Weekly round',
      every: 1,
      unit: 'week',
      template_id: 't1',
      company_id: 'c1',
    });
  });
});

describe('speed', () => {
  it('turns times into plain words and finds the middle one', async () => {
    const { median, speedWord } = await import('../../lib/speed');
    expect(median([900, 100, 200])).toBe(200);
    expect(speedWord(120).word).toBe('Fast');
    expect(speedWord(650).word).toBe('OK');
    expect(speedWord(2400).word).toBe('Slow');
  });
});
