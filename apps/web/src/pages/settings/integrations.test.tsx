import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { stateOf, type IntegrationEntry } from '../../lib/integrations';
import { IntegrationsPage } from './IntegrationsPage';

afterEach(() => vi.unstubAllGlobals());

const me = {
  user: { id: 'u1', name: 'Sipho' },
  workspace: {
    name: 'G',
    host: 'g',
    companies: [
      { id: 'c1', name: 'Ekasi iT Solutions' },
      { id: 'c2', name: 'Julocode' },
    ],
  },
  memberships: [],
  permissions: {
    owner: false,
    group: [],
    companies: { c1: ['integrations.connection.manage', 'integrations.connection.view'] },
    guest_company_ids: [],
  },
};

const paystack: IntegrationEntry = {
  key: 'paystack',
  category: 'payments',
  connect: 'keys',
  name: 'Paystack',
  summary: 'Cards, pay-by-bank and more.',
  best_for: 'Most businesses',
  mark: { initials: 'PS', color: '#0BA4DB' },
  steps: [
    'Sign in to your Paystack dashboard.',
    'Open Settings, then API Keys & Webhooks.',
    'Copy the keys.',
  ],
  dashboard_url: 'https://dashboard.paystack.com',
  fields: [
    { key: 'secret_key', label: 'Secret key', kind: 'secret', required: true },
    { key: 'public_key', label: 'Public key', kind: 'text', public: true, required: true },
  ],
  available: true,
  connections: [],
};

const page = (connections: IntegrationEntry['connections'] = []) => ({
  data: {
    categories: [
      { key: 'email_in', name: 'Receive email', summary: 'Bring your email in.' },
      { key: 'payments', name: 'Get paid online', summary: 'Pay buttons.' },
      { key: 'accounting', name: 'Accounting', summary: 'Later.' },
    ],
    entries: [
      {
        ...paystack,
        connections,
      },
      {
        key: 'imap',
        category: 'email_in',
        connect: 'imap',
        name: 'Any email account',
        summary: 'Email at your website host.',
        best_for: 'cPanel',
        mark: { initials: '✉', color: '#0F766E' },
        presets: [
          {
            value: 'host',
            label: 'My website host',
            imap_host: 'mail.yourcompany.co.za',
            imap_port: '993',
          },
          {
            value: 'gmail',
            label: 'Gmail',
            imap_host: 'imap.gmail.com',
            imap_port: '993',
            note: 'Use an app password.',
          },
        ],
        fields: [
          { key: 'address', label: 'Email address', kind: 'text', public: true, required: true },
          {
            key: 'imap_host',
            label: 'Incoming server (IMAP)',
            kind: 'text',
            advanced: true,
            required: true,
          },
        ],
        available: true,
        connections: [],
      },
      {
        key: 'xero',
        category: 'accounting',
        connect: 'soon',
        soon: 'Coming in Sprint 36',
        name: 'Xero',
        summary: 'Kept in step with Xero.',
        best_for: 'Xero users',
        mark: { initials: 'X', color: '#13B5EA' },
        available: false,
        connections: [],
      },
    ],
    manage: { group: false, companies: ['c1'] },
  },
});

describe('integrations', () => {
  it('describes each state in words, never colour alone', () => {
    expect(stateOf(paystack, 'c1').label).toBe('Not connected');
    const connected = {
      ...paystack,
      connections: [
        {
          id: 'x',
          company_id: null,
          status: 'connected' as const,
          label: 'Live keys',
          detail: null,
          mode: 'live',
          settings: {},
          last_tested_at: null,
        },
      ],
    };
    expect(stateOf(connected, 'c1').label).toBe('Connected');
    expect(
      stateOf(
        {
          ...connected,
          connections: [{ ...connected.connections[0]!, status: 'needs_attention' as const }],
        },
        'c1',
      ).label,
    ).toBe('Needs attention');
    expect(stateOf({ ...paystack, connect: 'soon', soon: 'Coming in Sprint 36' }, 'c1').label).toBe(
      'Coming in Sprint 36',
    );
  });

  it('groups everything, searches, and connects with the three steps', async () => {
    let connected = false;
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /integrations': () =>
        json(
          page(
            connected
              ? [
                  {
                    id: 'k1',
                    company_id: 'c1',
                    status: 'connected',
                    label: 'Test keys',
                    detail: null,
                    mode: 'test',
                    settings: { public_key: 'pk_test_x' },
                    last_tested_at: '2026-12-22T10:00:00Z',
                  },
                ]
              : [],
          ),
        ),
      'PUT /integrations/paystack': () => {
        connected = true;
        return json({
          data: { id: 'k1', status: 'connected', message: 'Connected to Paystack in test mode.' },
        });
      },
    });
    const user = userEvent.setup();
    renderRoutes([at('/settings/integrations', <IntegrationsPage />)], '/settings/integrations');

    expect(await screen.findByRole('heading', { name: 'Get paid online' })).toBeTruthy();
    expect(screen.getByText(/connect one card option/)).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Xero: Coming in Sprint 36' })).toHaveProperty(
      'disabled',
      true,
    );

    await user.type(screen.getByPlaceholderText(/Search/), 'gmail');
    expect(screen.queryByRole('heading', { name: 'Get paid online' })).toBeNull();
    await user.clear(screen.getByPlaceholderText(/Search/));

    await user.click(screen.getByRole('button', { name: 'Connect Paystack' }));
    const drawer = screen.getByRole('dialog', { name: 'Connect Paystack' });
    expect(within(drawer).getByText('Open Settings, then API Keys & Webhooks.')).toBeTruthy();
    await user.type(within(drawer).getByLabelText('Secret key'), 'sk_test_abc');
    await user.type(within(drawer).getByLabelText('Public key'), 'pk_test_x');
    await user.click(within(drawer).getByRole('button', { name: 'Test and connect' }));

    expect(await within(drawer).findByText('Connected to Paystack in test mode.')).toBeTruthy();
    const put = seen.find((r) => r.method === 'PUT')!;
    expect(await put.clone().json()).toEqual({
      company_id: 'c1',
      values: { secret_key: 'sk_test_abc', public_key: 'pk_test_x' },
    });
    await waitFor(() => expect(within(drawer).getByText(/Connected: Test keys/)).toBeTruthy());
    expect(within(drawer).getByText('Test mode')).toBeTruthy();
    expect(within(drawer).getByText('Saved. Leave empty to keep it.')).toBeTruthy();
  });

  it('fills in mail server details from where the email is hosted', async () => {
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /integrations': () => json(page()),
    });
    const user = userEvent.setup();
    renderRoutes(
      [at('/settings/integrations', <IntegrationsPage />)],
      '/settings/integrations?connect=imap',
    );
    const drawer = await screen.findByRole('dialog', { name: 'Connect Any email account' });
    expect(within(drawer).queryByLabelText('Incoming server (IMAP)')).toBeNull();
    await user.click(within(drawer).getByRole('button', { name: 'Gmail' }));
    expect(within(drawer).getByText('Use an app password.')).toBeTruthy();
    await user.click(within(drawer).getByRole('button', { name: 'Server details' }));
    expect(
      (within(drawer).getByLabelText('Incoming server (IMAP)') as HTMLInputElement).value,
    ).toBe('imap.gmail.com');
  });
});
