import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../test/render';
import { SecurityCompromisesPage } from './SecurityCompromisesPage';

afterEach(() => vi.unstubAllGlobals());

const staff = {
  id: 's1',
  name: 'Nomsa',
  email: 'n@uwh.example',
  role: 'support',
  abilities: ['customers.view', 'customers.pause'],
};
const open = {
  id: 'b1',
  title: 'Backup bucket briefly public',
  status: 'open',
  what_happened: 'A backup was readable for two hours.',
  data_kinds: 'Staff names and cell numbers',
  ours: false,
  people_estimate: 40,
  what_to_do: null,
  workspaces: [{ id: 'g1', name: 'Gatsheni Holdings' }],
  found_at: '2026-12-24T06:00:00Z',
  customers_told: 0,
  customers_told_at: null,
  regulator_ref: null,
  regulator_told_at: null,
  regulator_note: null,
  contained_at: null,
  closed_at: null,
  close_note: null,
  recorded_by: 'Nomsa',
  hours_open: 3,
};

describe('Security compromises', () => {
  it('shows the steps left and tells the owners in one press', async () => {
    let told = false;
    const calls = mockApi({
      'GET /hq/me': () => json({ data: staff, two_factor_setup_required: false }),
      'GET /hq/customers': () => json({ data: [] }),
      'GET /hq/security-compromises': () => json({ data: [open] }),
      'POST /hq/security-compromises/b1/tell-customers': () => {
        told = true;
        return json({
          data: [{ ...open, customers_told: 1, customers_told_at: '2026-12-24T09:00:00Z' }],
        });
      },
    });
    renderRoutes([at('/', <SecurityCompromisesPage />)], '/');
    expect(await screen.findByText('Backup bucket briefly public')).toBeInTheDocument();
    expect(screen.getByText('Tell the owners of 1 workspace')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /Open eServices/ })).toHaveAttribute(
      'href',
      'https://eservices.inforegulator.org.za/',
    );
    await userEvent.click(screen.getByRole('button', { name: 'Tell the owners now' }));
    expect(await screen.findByText(/1 of 1 workspaces’ owners told/)).toBeInTheDocument();
    await waitFor(() => expect(told).toBe(true));
    expect(calls.length).toBeGreaterThan(0);
  });
});
