import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { json, mockApi, renderRoutes } from '../test/render';
import { hqRoutes } from './routes';

const owner = {
  id: 's1',
  name: 'Nomsa',
  email: 'nomsa@uwh.example',
  role: 'owner',
  abilities: ['platform.manage', 'customers.view'],
};
const state = (on: boolean) => ({
  on,
  days: 90,
  changed_at: null,
  workspaces: [
    {
      group_id: 'g1',
      name: 'Kasi Cafe',
      cancelled_on: '2027-01-01',
      deletes_on: '2027-04-01',
      warned_on: '2027-03-02',
      final_on: null,
      deleted_at: null,
      state: on ? 'warned' : 'kept',
    },
    {
      group_id: 'g2',
      name: 'Old Shop',
      cancelled_on: '2026-09-01',
      deletes_on: null,
      warned_on: '2026-10-31',
      final_on: '2026-11-23',
      deleted_at: '2026-11-30T01:10:00Z',
      state: 'deleted',
    },
  ],
});

afterEach(() => vi.unstubAllGlobals());

describe('cancelled workspaces (53I)', () => {
  it('shows the switch on, the dates and who was emailed, and turns it off with a POPIA warning', async () => {
    const seen = mockApi({
      'GET /hq/me': () => json({ data: owner, two_factor_setup_required: false }),
      'GET /hq/cancelled-data': () => json({ data: state(true) }),
      'PUT /hq/cancelled-data': () => json({ data: state(false) }),
    });
    renderRoutes(hqRoutes, '/cancelled-workspaces');
    const toggle = await screen.findByRole('switch', {
      name: 'Delete cancelled workspaces after 90 days',
    });
    expect(toggle).toHaveAttribute('aria-checked', 'true');
    expect(screen.getByText('Kasi Cafe')).toBeInTheDocument();
    expect(screen.getByText('Emailed', { selector: 'span' })).toBeInTheDocument();
    expect(screen.getByText(/Deletes 0?1 Apr 2027/)).toBeInTheDocument();
    expect(screen.getByText('Old Shop')).toBeInTheDocument();

    await userEvent.click(toggle);
    expect(await screen.findByRole('status')).toHaveTextContent(/kept with no end date/);
    expect(toggle).toHaveAttribute('aria-checked', 'false');
    expect(screen.getByText('Not deleted while off')).toBeInTheDocument();
    expect(
      await seen
        .find((r) => r.method === 'PUT')
        ?.clone()
        .json(),
    ).toEqual({ on: false });
  });
});
