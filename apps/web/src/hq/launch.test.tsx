import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../test/render';
import { LaunchPage } from './LaunchPage';

afterEach(() => vi.unstubAllGlobals());

const owner = {
  id: 'h1',
  name: 'Muzi',
  email: 'm@uwh.example',
  role: 'owner',
  abilities: ['customers.view', 'platform.manage', 'pilot.manage'],
};
const state = (launched: boolean) => ({
  data: {
    launched_at: launched ? '2027-05-10T08:00:00Z' : null,
    launched_by: launched ? 'Muzi' : null,
    sign_ups: launched ? 'open' : 'waitlist',
    safeguards_required: launched,
    preflight: [
      { key: 'readiness', label: 'All launch checks passed', detail: '9 of 10', done: false },
      { key: 'packages', label: 'Packages on sale', detail: '3 on the website', done: true },
    ],
    ready: false,
    monitoring: {
      sign_ups_today: 12,
      sign_ups_7d: 40,
      trials_running: 38,
      payments_failing: 1,
      incidents_open: 0,
      feedback_waiting: 0,
      cells_not_reporting: 0,
    },
    on_duty: { primary: 'Thandi', backup: 'Sizwe' },
    rota: [{ date: '2027-05-10', weekday: 'Mon', primary: null, backup: null, note: null }],
    staff: [
      { id: 's1', name: 'Thandi' },
      { id: 's2', name: 'Sizwe' },
    ],
  },
});

describe('HQ launch (Sprint 52)', () => {
  it('lets an owner open the doors with a reason, and shows what to watch', async () => {
    let launched = false;
    const calls = mockApi({
      'GET /hq/me': () => json({ data: owner, two_factor_setup_required: false }),
      'GET /hq/launch': () => json(state(launched)),
      'POST /hq/launch/open': () => {
        launched = true;
        return json(state(true));
      },
      'PUT /hq/launch/rota/2027-05-10': () => json({ data: [] }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/launch', <LaunchPage />)], '/launch');

    const open = await screen.findByRole('button', { name: /Open the doors/ });
    expect(open).toBeDisabled();
    expect(screen.getByText(/On duty today/)).toHaveTextContent('Thandi');
    const watch = screen.getByRole('region', { name: 'Watch closely' });
    expect(within(watch).getByText('Payments failing').parentElement).toHaveClass('border-red-300');
    await user.type(
      screen.getByLabelText(/Say why/),
      'Pen test booked for next week; pilot customers agreed',
    );
    await user.click(open);
    const post = calls.find((r) => r.method === 'POST');
    expect(await post!.clone().json()).toEqual({
      override: 'Pen test booked for next week; pilot customers agreed',
    });
    expect(await screen.findByText(/Open to South African businesses since/)).toBeInTheDocument();

    await user.selectOptions(screen.getByLabelText('On duty 2027-05-10'), 's1');
    const put = calls.find((r) => r.method === 'PUT');
    expect(await put!.clone().json()).toEqual({ primary_id: 's1', backup_id: null });
  });
});
