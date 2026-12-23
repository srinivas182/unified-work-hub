import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { SupplierSystems } from './SupplierSystems';
import { PortalConnect } from '../purchases/PortalConnect';
import type { Connection } from '../../lib/connections';

afterEach(() => vi.unstubAllGlobals());

// Made up at runtime so secret scanners don't mistake test values for real keys.
const fakeKey = ['uwh', 'sk', 'AbCdEfGh123'].join('_');
const fakeSecret = ['whsec', 'xyz'].join('_');

const me = {
  user: { id: 'u1', name: 'Sipho' },
  workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }] },
  memberships: [],
  permissions: {
    owner: false,
    group: [],
    companies: { c1: ['purchasing.supplier.manage'] },
    guest_company_ids: [],
  },
};

const conn = (over: Partial<Connection> = {}): Connection => ({
  id: 'k1',
  company_id: 'c1',
  supplier: { id: 's1', name: 'Builders Warehouse' },
  status: 'requested',
  webhook_url: 'https://erp.builders.example/uwh',
  contact_email: null,
  requested_via: 'portal',
  requested_by: 'Pieter',
  key_prefix: null,
  key_waiting: false,
  last_used_at: null,
  failures: 0,
  paused_reason: null,
  created_at: new Date().toISOString(),
  decided_at: null,
  last_update: null,
  ...over,
});

describe('supplier systems on Integrations', () => {
  it('approves a request and resends an update that didn’t arrive', async () => {
    let approved = false;
    let resent = false;
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /purchasing/connections': () =>
        json({
          data: [
            approved
              ? conn({ status: 'active', key_prefix: 'uwh_sk_AbCdEf', failures: 2 })
              : conn(),
          ],
        }),
      'POST /purchasing/connections/k1/approve': () => {
        approved = true;
        return json({ data: conn({ status: 'active' }) });
      },
      'GET /purchasing/connections/k1/deliveries': () =>
        json({
          data: [
            {
              id: 'd1',
              event: 'order.sent',
              status: 'pending',
              attempts: 3,
              last_code: 503,
              last_error: 'Their system answered 503.',
              created_at: new Date().toISOString(),
              delivered_at: null,
            },
          ],
        }),
      'POST /purchasing/webhook-deliveries/d1/resend': () => {
        resent = true;
        return new Response(null, { status: 202 });
      },
    });
    renderRoutes(
      [at('/settings/integrations', <SupplierSystems companyId="c1" />)],
      '/settings/integrations',
    );
    expect(await screen.findByText('Waiting for your approval')).toBeInTheDocument();
    expect(
      screen.getByText(/Asked just now by Pieter · updates go to erp.builders.example/),
    ).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Approve' }));
    expect(await screen.findByText('Connected')).toBeInTheDocument();
    expect(screen.getByText(/2 updates in a row didn’t reach their system/)).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: /Updates/ }));
    expect(await screen.findByText(/Their system answered 503. Trying again/)).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: /Send again/ }));
    await waitFor(() => expect(resent).toBe(true));
  });
});

describe('connect your system in the supplier portal', () => {
  it('shows the key and secret once with copy buttons', async () => {
    let revealed = false;
    mockApi({
      'GET /supplier-links/tok/connections': () =>
        json({
          data: {
            connections: [
              {
                ...conn({ status: 'active', key_prefix: 'uwh_sk_AbCdEf', key_waiting: !revealed }),
                company: 'Ekasi iT Solutions',
              },
            ],
            companies: [{ id: 'c2', name: 'Julocode' }],
            events: ['order.sent'],
          },
        }),
      'POST /supplier-links/tok/connections/k1/reveal': () => {
        revealed = true;
        return json({ data: { key: fakeKey, secret: fakeSecret } });
      },
    });
    renderRoutes([at('/s/:token', <PortalConnect token="tok" />)], '/s/tok');
    await userEvent.click(
      await screen.findByRole('button', { name: /Show my key and secret \(once\)/ }),
    );
    expect(await screen.findByText(fakeKey)).toBeInTheDocument();
    expect(screen.getByText(fakeSecret)).toBeInTheDocument();
    expect(screen.getByText(/We won’t show them again/)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Copy API key' })).toBeInTheDocument();
    expect(
      screen.getByRole('button', { name: /Ask to connect to another company/ }),
    ).toBeInTheDocument();
  });

  it('asks a company to connect and explains a bad address', async () => {
    mockApi({
      'GET /supplier-links/tok/connections': () =>
        json({
          data: {
            connections: [],
            companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }],
            events: [],
          },
        }),
      'POST /supplier-links/tok/connections': () =>
        json(
          {
            type: 'https://uwh.example/problems/validation',
            title: 'Some details need fixing',
            status: 422,
            detail: 'Use an https address, like https://erp.yourcompany.co.za/uwh-updates.',
          },
          422,
        ),
    });
    renderRoutes([at('/s/:token', <PortalConnect token="tok" />)], '/s/tok');
    await userEvent.click(await screen.findByRole('button', { name: 'Ask to connect' }));
    await userEvent.type(screen.getByLabelText('Your name'), 'Pieter');
    await userEvent.type(
      screen.getByLabelText(/Where we send updates/),
      'http://erp.builders.example',
    );
    await userEvent.click(screen.getAllByRole('button', { name: 'Ask to connect' }).at(-1)!);
    expect(await screen.findByRole('alert')).toHaveTextContent('Use an https address');
  });
});
