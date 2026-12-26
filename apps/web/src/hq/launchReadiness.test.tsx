import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../test/render';
import { LaunchReadinessPage } from './LaunchReadinessPage';

afterEach(() => vi.unstubAllGlobals());

const admin = {
  id: 'h1',
  name: 'Thabo',
  email: 't@uwh.example',
  role: 'admin',
  abilities: ['customers.view', 'platform.manage'],
};

describe('HQ launch readiness (Sprint 51)', () => {
  it('lists every launch check, runs the load test on staging and confirms with evidence', async () => {
    const calls = mockApi({
      'GET /hq/me': () => json({ data: admin, two_factor_setup_required: false }),
      'GET /hq/launch-readiness': () =>
        json({
          data: {
            done: 2,
            total: 3,
            ready: false,
            checks: [
              {
                key: 'pen_test_internal',
                label: 'Internal penetration test and fixes',
                why: 'Done in Sprint 31.',
                kind: 'built',
                done: true,
              },
              {
                key: 'scope',
                label: 'Launch scope confirmed',
                why: 'Confirmed by Muzi.',
                kind: 'worked_out',
                done: true,
              },
              {
                key: 'load_test',
                label: 'Load test to the launch targets on staging',
                why: '200 people at once.',
                kind: 'manual',
                done: false,
                note: null,
                link: null,
                started_at: null,
              },
            ],
          },
        }),
      'POST /hq/launch-readiness/load-test': () =>
        json({
          data: { started: true, message: 'Started: 200 people at once for 10m on staging.' },
        }),
      'PUT /hq/launch-readiness/load_test': () => json({ data: {} }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/launch-readiness', <LaunchReadinessPage />)], '/launch-readiness');

    expect(
      await screen.findByRole('img', { name: '2 of 3 launch checks passed' }),
    ).toBeInTheDocument();
    const row = within(screen.getByRole('list', { name: 'Launch checks' })).getAllByRole(
      'listitem',
    )[2]!;
    await user.click(within(row).getByRole('button', { name: /Run on staging/ }));
    expect(await within(row).findByRole('status')).toHaveTextContent('Started: 200 people at once');
    await user.click(within(row).getByRole('button', { name: 'Confirm with evidence' }));
    await user.type(
      within(row).getByLabelText(/What was done/),
      'p95 310 ms, p99 890 ms, 0.1% errors',
    );
    await user.click(within(row).getByRole('button', { name: 'Confirm passed' }));
    const put = calls.find((r) => r.method === 'PUT');
    expect(await put!.clone().json()).toEqual({
      done: true,
      note: 'p95 310 ms, p99 890 ms, 0.1% errors',
      link: null,
    });
  });
});
