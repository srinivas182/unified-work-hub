import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import { at, json, mockApi, renderRoutes } from '../test/render';
import { HubToCheck, TrialBar } from './GettingStarted';
import { daysLeftText } from '../lib/gettingStarted';

afterEach(() => vi.unstubAllGlobals());

const me = (trial: unknown, owner = true) => ({
  user: { id: 'u1', name: 'Muzi' },
  workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Ekasi' }] },
  memberships: [],
  permissions: { owner, group: [], companies: {}, guest_company_ids: [] },
  trial,
});

describe('getting started after sign-up', () => {
  it('shows owners how long the free trial has left, and turns amber at the end', async () => {
    mockApi({
      'GET /me': () =>
        json({ data: me({ package: 'Growth', ends_on: '2027-01-18', days_left: 12 }) }),
    });
    renderRoutes([at('/', <TrialBar />)], '/');
    expect(await screen.findByText('12 days left in your free trial')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Choose a package' })).toHaveAttribute(
      'href',
      '/settings/modules',
    );
    expect(daysLeftText(1)).toBe('1 day left in your free trial');
    expect(daysLeftText(0)).toBe('Last day of your free trial');
  });

  it('hides the trial bar from staff', async () => {
    mockApi({
      'GET /me': () =>
        json({ data: me({ package: 'Growth', ends_on: '2027-01-18', days_left: 2 }, false) }),
    });
    const { container } = renderRoutes([at('/', <TrialBar />)], '/');
    await waitFor(() => expect(container.textContent).toBe(''));
  });

  it('offers the hub built from the sign-up words, and stops tips from the email link', async () => {
    const seen = mockApi({
      'GET /setup/getting-started': () =>
        json({
          data: {
            trial: null,
            description: 'We fix laptops and networks for small offices.',
            tips_off: false,
            signed_up: true,
          },
        }),
      'POST /setup/getting-started/tips-off': () => json({ status: 'stopped' }),
    });
    renderRoutes([at('/', <HubToCheck />)], '/?tips=off');
    expect(await screen.findByText('Your hub is ready to check')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Check my hub' })).toHaveAttribute(
      'href',
      '/setup?from=sign-up',
    );
    expect(await screen.findByText('Done: we won’t send any more tips.')).toBeInTheDocument();
    expect(
      seen.some((r) => r.method === 'POST' && r.url.endsWith('/setup/getting-started/tips-off')),
    ).toBe(true);
  });
});
