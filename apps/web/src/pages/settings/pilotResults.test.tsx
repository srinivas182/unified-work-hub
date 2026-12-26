import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { PilotResultsPage } from './PilotResultsPage';

afterEach(() => vi.unstubAllGlobals());

const result = {
  company_id: 'c1',
  company: 'Ekasi iT Solutions',
  go_live_on: '2027-04-05',
  latest_on: '2027-04-26',
  weeks: 3,
  compare: [
    {
      key: 'late_percent',
      label: 'Jobs finished later than promised',
      unit: '%',
      before: 30,
      now: 12,
      source: 'measured',
      better: true,
      change_percent: -60,
    },
    {
      key: 'admin_hours_per_week',
      label: 'Hours a week spent chasing, re-typing and searching',
      unit: 'hours a week',
      before: 18,
      now: null,
      source: null,
      better: null,
      change_percent: null,
    },
  ],
  trend: [
    { on: '2027-04-05', jobs_done_7d: 27, late_percent: 25 },
    { on: '2027-04-26', jobs_done_7d: 31, late_percent: 12 },
  ],
  after: null,
  improved: 1,
  compared: 1,
};

describe('Pilot results (Sprint 50)', () => {
  it('shows each measure before and now, the weekly trend, and saves the end-of-pilot answers', async () => {
    const calls = mockApi({
      'GET /setup/results': () =>
        json({
          data: [result],
          questions: [
            {
              key: 'admin_hours_per_week',
              label: 'Hours a week spent chasing, re-typing and searching now',
              max: 10000,
            },
          ],
        }),
      'PUT /setup/results/c1/after': () => json({ data: [result] }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/settings/pilot-results', <PilotResultsPage />)], '/settings/pilot-results');

    expect(await screen.findByText('Better on 1 of 1 measures')).toBeInTheDocument();
    const late = within(screen.getByRole('list', { name: 'Before and now' })).getAllByRole(
      'listitem',
    )[0]!;
    expect(late).toHaveTextContent('30%');
    expect(late).toHaveTextContent('12%');
    expect(late).toHaveTextContent('-60%');
    expect(
      screen.getByRole('img', { name: /Jobs finished late \(%\): 05 Apr 25%, 26 Apr 12%/ }),
    ).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /Download the report/ })).toHaveAttribute(
      'href',
      expect.stringContaining('/api/v1/setup/results/pdf'),
    );

    await user.type(screen.getByLabelText(/Hours a week spent chasing/), '10');
    await user.type(screen.getByLabelText('What changed most?'), 'Nobody asks who is on a job.');
    await user.click(screen.getByRole('button', { name: /Save answers/ }));
    const put = calls.find((r) => r.method === 'PUT');
    expect(await put!.clone().json()).toEqual({
      values: { admin_hours_per_week: 10, changed: 'Nobody asks who is on a job.' },
    });
    expect(await screen.findByText('Saved')).toBeInTheDocument();
  });
});
