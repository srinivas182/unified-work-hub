import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../../test/render';
import { DevelopersPage } from './DevelopersPage';
import type { DevelopersData, ApiKeyRow, Webhook } from '../../../lib/developers';

afterEach(() => vi.unstubAllGlobals());

// Made up at runtime so secret scanners don't mistake test values for real keys.
const fakeKey = ['uwh', 'live', 'AbCdEfGh1234567890'].join('_');
const fakeSecret = ['whsec', 'xyz123'].join('_');

const me = {
  user: { id: 'u1', name: 'Muzi' },
  workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }] },
  memberships: [],
  modules_off: { c1: [] },
  permissions: {
    owner: false,
    group: [],
    companies: { c1: ['developers.api.manage'] },
    guest_company_ids: [],
  },
};

const key = (over: Partial<ApiKeyRow> = {}): ApiKeyRow => ({
  id: 'k1',
  company_id: 'c1',
  name: 'Sage sync',
  prefix: 'uwh_live_AbCdEfG',
  scopes: ['work.read', 'developers.me'],
  allowed_ips: [],
  made_by: 'Muzi',
  created_at: new Date().toISOString(),
  last_used_at: null,
  expires_at: null,
  revoked_at: null,
  status: 'on',
  ...over,
});

const hook = (over: Partial<Webhook> = {}): Webhook => ({
  id: 'w1',
  company_id: 'c1',
  url: 'https://erp.partner.example/uwh',
  description: null,
  events: ['job.created'],
  active: true,
  paused_reason: null,
  failures: 0,
  old_secret_until: null,
  created_at: new Date().toISOString(),
  last_delivery: null,
  ...over,
});

const page = (over: Partial<DevelopersData> = {}): DevelopersData => ({
  keys: [],
  webhooks: [],
  scopes: [
    {
      scope: 'work.read',
      label: 'See jobs',
      module: 'work',
      module_name: 'Jobs',
      on: true,
      routes: ['api.v1.jobs.index'],
    },
    {
      scope: 'work.write',
      label: 'Create jobs',
      module: 'work',
      module_name: 'Jobs',
      on: true,
      routes: ['api.v1.jobs.store'],
    },
    {
      scope: 'billing.read',
      label: 'See invoices',
      module: 'billing',
      module_name: 'Billing',
      on: false,
      routes: ['api.v1.billing.invoices.index'],
    },
    {
      scope: 'developers.me',
      label: 'Check the key',
      module: 'developers',
      module_name: 'Developers',
      on: true,
      routes: ['api.v1.developers.me'],
    },
  ],
  events: [
    { event: 'job.created', label: 'A job was created' },
    { event: 'invoice.issued', label: 'An invoice was issued' },
  ],
  expiry_choices: [30, 90, 365],
  per_minute: 300,
  ...over,
});

describe('Settings → Developers', () => {
  it('makes a read-only key, shows it once with a test command, and turns a key off', async () => {
    let sent: Record<string, unknown> | null = null;
    let revoked = false;
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /developers': () =>
        json({ data: page({ keys: sent ? [key({ status: revoked ? 'off' : 'on' })] : [] }) }),
      'POST /developers/keys': async (r) => {
        sent = (await r.json()) as Record<string, unknown>;
        return json({ data: key({ key: fakeKey }) }, 201);
      },
      'GET /developers/keys/k1/requests': () =>
        json({
          data: [
            { method: 'POST', route: 'jobs.store', status: 201, at: new Date().toISOString() },
          ],
        }),
      'POST /developers/keys/k1/revoke': () => {
        revoked = true;
        return json({ data: key({ status: 'off' }) });
      },
    });
    renderRoutes([at('/settings/developers', <DevelopersPage />)], '/settings/developers');
    expect(await screen.findByText('No API keys yet')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: /New API key/ }));
    const dialog = screen.getByRole('dialog', { name: 'New API key' });
    // Read only is picked first; switched-off modules can't be ticked.
    expect(within(dialog).getByRole('button', { name: /Read only/ })).toHaveAttribute(
      'aria-pressed',
      'true',
    );
    expect(within(dialog).getByRole('checkbox', { name: /See invoices/ })).toBeDisabled();
    await userEvent.click(within(dialog).getByRole('button', { name: 'Make key' }));
    expect(within(dialog).getByRole('alert')).toHaveTextContent('Give the key a name');
    await userEvent.type(within(dialog).getByLabelText(/Name/), 'Sage sync');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Make key' }));
    await waitFor(() =>
      expect(sent).toMatchObject({
        company_id: 'c1',
        name: 'Sage sync',
        scopes: ['work.read'],
        expires_in_days: 365,
      }),
    );
    expect(await screen.findByText(/You won’t see it again/)).toBeInTheDocument();
    expect(screen.getByLabelText('Test the key')).toHaveTextContent(`Bearer ${fakeKey}`);
    await userEvent.click(screen.getByRole('button', { name: 'Done' }));
    await userEvent.click(await screen.findByRole('button', { name: /Activity/ }));
    expect(await screen.findByText('POST jobs.store')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Turn off' }));
    await userEvent.click(screen.getByRole('button', { name: 'Turn off key' }));
    await waitFor(() => expect(revoked).toBe(true));
    expect(await screen.findByText('Turned off')).toBeInTheDocument();
  });

  it('adds a webhook, shows the secret once, tests it and resends a failed delivery', async () => {
    let added = false;
    let resent = false;
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /developers': () =>
        json({ data: page({ webhooks: added ? [hook({ failures: 3 })] : [] }) }),
      'POST /developers/webhooks': () => {
        added = true;
        return json({ data: hook({ secret: fakeSecret }) }, 201);
      },
      'POST /developers/webhooks/w1/test': () =>
        json({
          data: {
            id: 'p1',
            event: 'ping',
            status: 'delivered',
            attempts: 1,
            last_code: 200,
            last_error: null,
            created_at: new Date().toISOString(),
            delivered_at: new Date().toISOString(),
            payload: {},
          },
        }),
      'GET /developers/webhooks/w1/deliveries': () =>
        json({
          data: [
            {
              id: 'd1',
              event: 'job.created',
              status: 'pending',
              attempts: 3,
              last_code: 503,
              last_error: 'Their system answered 503.',
              created_at: new Date().toISOString(),
              delivered_at: null,
              payload: { id: 'd1' },
            },
          ],
        }),
      'POST /developers/deliveries/d1/resend': () => {
        resent = true;
        return json({ data: {} });
      },
    });
    renderRoutes([at('/settings/developers', <DevelopersPage />)], '/settings/developers');
    await userEvent.click(await screen.findByRole('tab', { name: /Webhooks/ }));
    await userEvent.click(screen.getByRole('button', { name: /Add webhook/ }));
    const dialog = screen.getByRole('dialog', { name: 'Add a webhook' });
    await userEvent.clear(within(dialog).getByLabelText(/Address/));
    await userEvent.type(
      within(dialog).getByLabelText(/Address/),
      'https://erp.partner.example/uwh',
    );
    await userEvent.click(within(dialog).getByRole('button', { name: 'Add webhook' }));
    expect(await screen.findByText(fakeSecret)).toBeInTheDocument();
    expect(await screen.findByText('Failing (3 in a row)')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: /Send test/ }));
    expect(await screen.findByText(/their system answered 200/)).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: /Delivery log/ }));
    expect(await screen.findByText(/Retrying: Their system answered 503/)).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: /Resend/ }));
    await waitFor(() => expect(resent).toBe(true));
  });

  it('shows the guide with the scopes and signature checks', async () => {
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /developers': () => json({ data: page() }),
    });
    renderRoutes([at('/settings/developers', <DevelopersPage />)], '/settings/developers');
    await userEvent.click(await screen.findByRole('tab', { name: /API guide/ }));
    expect(screen.getByText('work.write')).toBeInTheDocument();
    expect(screen.getByText(/Billing is switched off/)).toBeInTheDocument();
    await userEvent.click(screen.getByRole('tab', { name: 'Python' }));
    expect(screen.getByLabelText('Check the signature in Python')).toHaveTextContent(
      'hmac.compare_digest',
    );
  });
});
