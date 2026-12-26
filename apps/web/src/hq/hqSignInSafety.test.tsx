import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { json, mockApi, renderRoutes } from '../test/render';
import { hqRoutes } from './routes';

const admin = {
  id: 's1',
  name: 'Nomsa',
  email: 'nomsa@uwh.example',
  role: 'admin',
  abilities: ['customers.view'],
};

afterEach(() => vi.unstubAllGlobals());

describe('HQ sign-in safety (54A-2)', () => {
  it('lists passkeys with the safety checks, and removes one', async () => {
    let keys = [
      { id: 'p1', name: 'Work laptop', created_at: '2026-12-20T08:00:00Z', last_used_at: null },
    ];
    mockApi({
      'GET /hq/me': () => json({ data: admin, two_factor_setup_required: false }),
      'GET /hq/passkeys': () => json({ data: keys }),
      'DELETE /hq/passkeys/p1': () => {
        keys = [];
        return json({ status: 'removed' });
      },
    });
    renderRoutes(hqRoutes, '/my-sign-in');
    expect(await screen.findByRole('heading', { name: 'My sign-in' })).toBeInTheDocument();
    expect(await screen.findByText('Work laptop')).toBeInTheDocument();
    expect(screen.getByText('1 added')).toBeInTheDocument();
    expect(screen.getByText('After 30 minutes without activity')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'My sign-in' })).toBeInTheDocument();

    await userEvent.click(screen.getByRole('button', { name: 'Remove Work laptop' }));
    expect(await screen.findByText('No passkeys yet.')).toBeInTheDocument();
  });

  it('explains an idle sign-out on the sign-in page', async () => {
    mockApi({});
    renderRoutes(hqRoutes, '/sign-in?reason=idle');
    expect(
      await screen.findByText(
        'You were signed out after 30 minutes without activity, to keep HQ safe.',
      ),
    ).toBeInTheDocument();
  });
});
