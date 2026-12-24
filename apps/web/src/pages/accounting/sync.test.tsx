import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import type { SyncStatus } from '../../lib/accounting';
import { SyncView } from './SyncView';
import { SyncReturn } from './SyncReturn';

afterEach(() => vi.unstubAllGlobals());

const none: SyncStatus = {
  available: [
    { key: 'xero', name: 'Xero', keys_connected: true, sign_in: 'page' },
    { key: 'sage', name: 'Sage', keys_connected: true, sign_in: 'login' },
  ],
  connection: null,
  counts: {
    sent_invoices: 0,
    sent_payments: 0,
    brought_invoices: 0,
    brought_payments: 0,
    matched: 0,
  },
  activity: [],
  issues: [],
};
const conn = {
  provider: 'xero',
  provider_name: 'Xero',
  organisation: 'Ekasi iT Solutions (Pty) Ltd',
  status: 'connected' as const,
  start_on: '2026-12-01',
  send: true,
  bring: true,
  sales_account: '200',
  bank_account: 'acc-fnb',
  bank_account_name: 'FNB Business',
  last_synced_at: new Date().toISOString(),
  last_error: null,
  next_sync_at: null,
};
const connected: SyncStatus = {
  ...none,
  connection: conn,
  counts: {
    sent_invoices: 12,
    sent_payments: 8,
    brought_invoices: 3,
    brought_payments: 5,
    matched: 2,
  },
  activity: [
    {
      kind: 'invoice',
      origin: 'here',
      label: 'EKA-0042',
      amount_minor: 115000,
      at: new Date().toISOString(),
    },
    {
      kind: 'payment',
      origin: 'there',
      label: 'X-1001',
      amount_minor: 230000,
      at: new Date().toISOString(),
    },
  ],
  issues: [
    {
      id: 'i1',
      kind: 'voided_there',
      label: 'EKA-0040',
      message: 'Voided in Xero. If nothing is owed any more, make a credit note for it here.',
      at: new Date().toISOString(),
    },
  ],
};

describe('Sync with Xero', () => {
  it('explains the sync and connects to Xero', async () => {
    const assign = vi.fn();
    vi.stubGlobal('location', {
      ...window.location,
      assign,
      origin: 'http://localhost:3000',
      search: '',
    });
    const seen = mockApi({
      'GET /accounting/sync': () => json({ data: none }),
      'POST /accounting/sync/connect': () =>
        json({ data: { url: 'https://login.xero.com/identity/connect/authorize?x=1' } }),
    });
    renderRoutes([at('/', <SyncView companyId="c1" canManage />)], '/');
    expect(await screen.findByText('Keep your accounting software in step')).toBeInTheDocument();
    expect(
      screen.getByText('Anything already in both is matched, not copied.'),
    ).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Connect to Xero' }));
    await waitFor(() =>
      expect(assign).toHaveBeenCalledWith('https://login.xero.com/identity/connect/authorize?x=1'),
    );
    const body = (await seen
      .find((r) => r.url.endsWith('/sync/connect'))!
      .clone()
      .json()) as Record<string, string>;
    expect(body).toMatchObject({
      company_id: 'c1',
      provider: 'xero',
      redirect_uri: 'http://localhost:3000/accounting/sync-return',
    });
  });

  it('says where to connect the group’s keys first', async () => {
    mockApi({
      'GET /accounting/sync': () =>
        json({
          data: {
            ...none,
            available: [{ key: 'xero', name: 'Xero', keys_connected: false, sign_in: 'page' }],
          },
        }),
    });
    renderRoutes([at('/', <SyncView companyId="c1" canManage />)], '/');
    expect(
      await screen.findByRole('link', { name: 'Integrations → Accounting software' }),
    ).toHaveAttribute('href', '/settings/integrations');
  });

  it('sets what syncs with accounts from Xero and starts the first sync', async () => {
    const seen = mockApi({
      'GET /accounting/sync': () =>
        json({
          data: {
            ...none,
            connection: {
              ...conn,
              status: 'setup',
              start_on: null,
              sales_account: null,
              bank_account: null,
            },
          },
        }),
      'GET /accounting/sync/accounts': () =>
        json({
          data: {
            sales: [{ code: '200', name: '200 · Sales' }],
            bank: [{ id: 'acc-fnb', name: 'FNB Business' }],
          },
        }),
      'PUT /accounting/sync/settings': () => json({ data: connected }),
      'POST /accounting/sync/run': () =>
        json({
          data: {
            result: {
              sent_invoices: 1,
              sent_payments: 0,
              brought_invoices: 0,
              brought_payments: 0,
              matched: 0,
              issues: 0,
            },
          },
        }),
    });
    renderRoutes([at('/', <SyncView companyId="c1" canManage />)], '/');
    expect(await screen.findByText('Connected to Xero')).toBeInTheDocument();
    expect(await screen.findByRole('option', { name: 'FNB Business' })).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Start syncing' }));
    await waitFor(() => expect(seen.some((r) => r.url.endsWith('/sync/run'))).toBe(true));
    const body = (await seen
      .find((r) => r.method === 'PUT')!
      .clone()
      .json()) as Record<string, unknown>;
    expect(body).toMatchObject({
      send: true,
      bring: true,
      sales_account: '200',
      bank_account: 'acc-fnb',
      bank_account_name: 'FNB Business',
    });
  });

  it('shows what was sent, brought and matched, what needs a look, and syncs now', async () => {
    mockApi({
      'GET /accounting/sync': () => json({ data: connected }),
      'POST /accounting/sync/run': () =>
        json({
          data: {
            result: {
              sent_invoices: 2,
              sent_payments: 1,
              brought_invoices: 1,
              brought_payments: 0,
              matched: 0,
              issues: 0,
            },
          },
        }),
    });
    renderRoutes([at('/', <SyncView companyId="c1" canManage />)], '/');
    expect(await screen.findByText(/In step with/)).toBeInTheDocument();
    expect(screen.getByText('Needs a look (1)')).toBeInTheDocument();
    expect(screen.getByText(/sent to Xero/)).toBeInTheDocument();
    expect(screen.getByText('R 1 150.00')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Sync now' }));
    expect(await screen.findByRole('status')).toHaveTextContent(
      'Sent 2 invoices and 1 payment to Xero, brought 1 invoice here.',
    );
  });

  it('connects Sage with a Sage user', async () => {
    const seen = mockApi({
      'GET /accounting/sync': () => json({ data: none }),
      'POST /accounting/sync/login': () =>
        json({ data: { company_id: 'c1', status: 'setup', organisations: [] } }),
    });
    renderRoutes([at('/', <SyncView companyId="c1" canManage />)], '/');
    await userEvent.type(
      await screen.findByLabelText('Sage user’s email address'),
      'sync@ekasi.co.za',
    );
    await userEvent.type(screen.getByLabelText('Password'), 'secret');
    await userEvent.click(screen.getByRole('button', { name: 'Connect to Sage' }));
    await waitFor(() => expect(seen.some((r) => r.url.endsWith('/sync/login'))).toBe(true));
    const body = (await seen
      .find((r) => r.url.endsWith('/sync/login'))!
      .clone()
      .json()) as Record<string, string>;
    expect(body).toMatchObject({
      company_id: 'c1',
      provider: 'sage',
      username: 'sync@ekasi.co.za',
      password: 'secret',
    });
  });

  it('passes QuickBooks’ company id on from the return page', async () => {
    const seen = mockApi({
      'POST /accounting/sync/complete': () =>
        json({ data: { company_id: 'c1', status: 'setup', organisations: [] } }),
    });
    renderRoutes(
      [at('/accounting/sync-return', <SyncReturn />)],
      '/accounting/sync-return?code=abc&realmId=9130357&state=' + 'a'.repeat(40),
    );
    expect(await screen.findByRole('status')).toBeInTheDocument();
    const body = (await seen[seen.length - 1]!.clone().json()) as Record<string, string>;
    expect(body).toMatchObject({ code: 'abc', realm_id: '9130357' });
  });

  it('finishes the sign-in on the return page', async () => {
    mockApi({
      'POST /accounting/sync/complete': () =>
        json({ data: { company_id: 'c1', status: 'setup', organisations: [] } }),
    });
    renderRoutes(
      [at('/accounting/sync-return', <SyncReturn />)],
      '/accounting/sync-return?code=abc&state=' + 'a'.repeat(40),
    );
    expect(await screen.findByRole('status')).toHaveTextContent('choose what syncs');
    expect(screen.getByRole('link', { name: 'Continue' })).toHaveAttribute(
      'href',
      '/accounting?tab=sync',
    );
  });
});
