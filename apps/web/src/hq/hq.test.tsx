import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { json, mockApi, renderRoutes } from '../test/render';
import { money } from './client';
import { hqRoutes } from './routes';

afterEach(() => vi.unstubAllGlobals());

const owner = {
  id: 's1',
  name: 'Nomsa',
  email: 'nomsa@uwh.example',
  role: 'owner',
  abilities: [
    'customers.view',
    'customers.pause',
    'features.manage',
    'packages.manage',
    'subscriptions.manage',
    'registry.manage',
    'audit.view',
  ],
};
const support = {
  ...owner,
  role: 'support',
  abilities: ['customers.view', 'customers.pause', 'features.manage', 'audit.view'],
};

const customer = {
  id: 'g1',
  name: 'Gatsheni Holdings',
  slug: 'gatsheni',
  status: 'active',
  cell: 'za-1',
  region: 'fra1',
  host: 'gatsheni.uwh.test',
  companies: 3,
  paid_seats_used: 12,
  guests: 4,
  usage_reported_at: null,
  created_at: null,
  subscription: {
    package_id: 'p1',
    package: 'Work Hub',
    version: 1,
    seats: 10,
    status: 'active',
    trial_ends_on: null,
    monthly_minor: 199000,
    currency: 'ZAR',
    over_by: 2,
  },
  features: [
    { key: 'passkeys', description: 'Sign in with a passkey', enabled: true, source: 'package' },
  ],
};

describe('HQ console', () => {
  it('formats money from minor units', () => {
    expect(money(199000, 'ZAR')).toContain('1');
    expect(money(199000, 'ZAR')).toMatch(/1[\s ,.]?990[.,]00/);
  });

  it('signs in with email, password and code', async () => {
    const seen = mockApi({
      'POST /hq/sign-in': () => json({ data: owner, two_factor_setup_required: false }),
      'GET /hq/me': () => json({ data: owner, two_factor_setup_required: false }),
      'GET /hq/customers': () => json({ data: [customer], meta: { total: 1 } }),
    });
    renderRoutes(hqRoutes, '/sign-in');

    await userEvent.type(screen.getByLabelText(/^Email/), 'nomsa@uwh.example');
    await userEvent.type(screen.getByLabelText(/^Password/), 'a-very-long-hq-password');
    await userEvent.type(screen.getByLabelText(/^Authenticator code/), '123456');
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' }));

    expect(await screen.findByText('1 customers')).toBeTruthy();
    const body = await seen
      .find((r) => r.method === 'POST' && r.url.endsWith('/hq/sign-in'))!
      .clone()
      .json();
    expect(body).toEqual({
      email: 'nomsa@uwh.example',
      password: 'a-very-long-hq-password',
      code: '123456',
    });
    expect(screen.getByText('Over by 2')).toBeTruthy();
  });

  it('sends staff without two-step to set-up first', async () => {
    mockApi({ 'GET /hq/me': () => json({ data: owner, two_factor_setup_required: true }) });
    renderRoutes(hqRoutes, '/customers');
    expect(await screen.findByRole('heading', { name: 'Set up two-step sign-in' })).toBeTruthy();
  });

  it('shows a customer and lets support override a feature, but not change the package', async () => {
    const seen = mockApi({
      'GET /hq/me': () => json({ data: support, two_factor_setup_required: false }),
      'GET /hq/customers/g1': () => json({ data: customer }),
      'PUT /hq/customers/g1/features/passkeys': () =>
        json({
          data: {
            ...customer,
            features: [{ ...customer.features[0], source: 'override', enabled: false }],
          },
        }),
    });
    renderRoutes(hqRoutes, '/customers/g1');

    expect(await screen.findByRole('heading', { name: 'Gatsheni Holdings' })).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Save' })).toBeNull(); // support can't bill
    await userEvent.selectOptions(screen.getByLabelText('Feature passkeys'), 'false');

    await waitFor(() => expect(seen.some((r) => r.method === 'PUT')).toBe(true));
    const body = await seen
      .find((r) => r.method === 'PUT')!
      .clone()
      .json();
    expect(body).toEqual({ enabled: false });
    expect(await screen.findByText(/set for this customer/)).toBeTruthy();
  });
});
