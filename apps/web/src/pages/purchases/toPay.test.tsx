import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { ToPayPage } from './ToPayPage';
import { PaymentBatchPage } from './PaymentBatchPage';
import type { BatchDetail, PayRow, ToPay } from '../../lib/payables';

afterEach(() => vi.unstubAllGlobals());

const row = (over: Partial<PayRow> = {}): PayRow => ({
  id: 'i1',
  reference: 'SI-AAA111',
  company_id: 'c1',
  supplier: { id: 's1', name: 'Rectron' },
  invoice_number: 'INV-1',
  invoice_date: '2026-12-01',
  due_date: '2027-01-10',
  due_date_given: true,
  total_minor: 115000,
  paid_minor: 0,
  owed_minor: 115000,
  currency: 'ZAR',
  state: 'new',
  state_words: 'New',
  overdue: false,
  days_late: 0,
  due_in_days: 6,
  on_hold: false,
  hold_words: null,
  has_bank_details: true,
  needs_approval: false,
  note: null,
  copy_of: null,
  batch: null,
  paid_on: null,
  ...over,
});

const page = (over: Partial<ToPay> = {}): ToPay => ({
  company_id: 'c1',
  currency: 'ZAR',
  totals: {
    owed_minor: 345000,
    overdue_minor: 230000,
    overdue_count: 1,
    due_week_minor: 115000,
    due_week_count: 1,
    ready_minor: 230000,
    on_hold_count: 0,
  },
  counts: { new: 1, waiting: 0, ready: 1, in_batch: 0, paid: 0 },
  invoices: [
    row(),
    row({
      id: 'i2',
      invoice_number: 'INV-2',
      total_minor: 230000,
      owed_minor: 230000,
      state: 'ready',
      state_words: 'Ready to pay',
      overdue: true,
      days_late: 12,
      due_in_days: null,
    }),
    row({
      id: 'i3',
      invoice_number: 'INV-3',
      state: 'ready',
      state_words: 'Ready to pay',
      on_hold: true,
      hold_words: 'New bank details waiting to be checked',
    }),
  ],
  paid: [],
  batches: [],
  has_approval_rule: false,
  can_manage: true,
  companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }],
  ...over,
});

const batch = (over: Partial<BatchDetail> = {}): BatchDetail => ({
  id: 'b1',
  number: 'PB-0001',
  company_id: 'c1',
  status: 'open',
  status_words: 'Not sent yet',
  invoice_count: 1,
  total_minor: 230000,
  currency: 'ZAR',
  downloaded: false,
  created_at: '2027-01-04T08:00:00Z',
  sent_at: null,
  paid_on: null,
  bank_reference: null,
  invoices: [
    {
      invoice_id: 'i2',
      supplier: { id: 's1', name: 'Rectron' },
      invoice_number: 'INV-2',
      due_date: '2026-12-23',
      amount_minor: 230000,
      paid: false,
      bank: { bank: 'FNB', account_ending: '1234' },
      problem: null,
    },
  ],
  problems: [],
  created_by: 'Nomsa',
  sent_by: null,
  paid_by: null,
  can_manage: true,
  can_download: true,
  can_change: true,
  can_send: true,
  can_mark_paid: false,
  file_columns: ['Beneficiary name', 'Account number', 'Branch code', 'Amount'],
  ...over,
});

describe('To pay', () => {
  it('shows totals at a glance, flags what is in the way, and makes a bank batch of what is ready', async () => {
    let made: Record<string, unknown> | undefined;
    mockApi({
      'GET /purchasing/to-pay': () => json({ data: page() }),
      'POST /purchasing/payment-batches': async (r) => {
        made = (await r.json()) as Record<string, unknown>;
        return json({ data: batch() }, 201);
      },
      'GET /purchasing/payment-batches/b1': () => json({ data: batch() }),
    });
    const user = userEvent.setup();
    const { router } = renderRoutes(
      [at('/to-pay', <ToPayPage />), at('/to-pay/batches/:batchId', <PaymentBatchPage />)],
      '/to-pay',
    );
    const totals = await screen.findByRole('region', { name: 'Totals' });
    expect(within(totals).getByText('R 2 300.00')).toBeTruthy();
    expect(within(totals).getByText('1 invoice past the due date')).toBeTruthy();
    expect(screen.getByText('12 days late', { exact: false })).toBeTruthy();
    expect(screen.getByText('On hold: new bank details to check')).toBeTruthy();
    // The one on hold can't be ticked; the other is ticked already.
    expect(screen.getByRole('checkbox', { name: 'Pay Rectron INV-3' })).toHaveProperty(
      'disabled',
      true,
    );
    expect(screen.getByRole('checkbox', { name: 'Pay Rectron INV-2' })).toHaveProperty(
      'checked',
      true,
    );
    expect(screen.getByRole('link', { name: 'Set a limit in Who approves what' })).toBeTruthy();

    await user.click(screen.getByRole('button', { name: /Make a bank batch · R 2 300.00/ }));
    await waitFor(() => expect(router.state.location.pathname).toBe('/to-pay/batches/b1'));
    expect(made).toEqual({ company_id: 'c1', invoice_ids: ['i2'] });
  });

  it('marks a new invoice ready to pay and says what happened', async () => {
    let sent: unknown;
    mockApi({
      'GET /purchasing/to-pay': () => json({ data: page() }),
      'POST /purchasing/to-pay/ready': async (r) => {
        sent = await r.json();
        return json({ data: { ready: 1, waiting: 0, skipped: [], words: '1 ready to pay.' } });
      },
    });
    const user = userEvent.setup();
    renderRoutes([at('/to-pay', <ToPayPage />)], '/to-pay');
    await user.click(await screen.findByRole('button', { name: 'Mark ready to pay' }));
    expect(await screen.findByText('1 ready to pay.')).toBeTruthy();
    expect(sent).toEqual({ invoice_ids: ['i1'] });
  });

  it('starts people off when there is nothing to pay', async () => {
    mockApi({
      'GET /purchasing/to-pay': () =>
        json({
          data: page({
            invoices: [],
            totals: { ...page().totals, owed_minor: 0, overdue_minor: 0, overdue_count: 0 },
          }),
        }),
    });
    renderRoutes([at('/to-pay', <ToPayPage />)], '/to-pay');
    expect(await screen.findByText('Nothing to pay')).toBeTruthy();
    expect(screen.getByRole('link', { name: 'Check supplier invoices' }).getAttribute('href')).toBe(
      '/purchases?tab=invoices',
    );
    expect(screen.getByText('Nothing late. Well done.')).toBeTruthy();
  });

  it('shows what we owe each supplier by how late it is', async () => {
    mockApi({
      'GET /purchasing/to-pay': () => json({ data: page() }),
      'GET /purchasing/to-pay/suppliers': () =>
        json({
          data: {
            company_id: 'c1',
            as_at: '2027-01-04',
            total_minor: 345000,
            buckets: {
              current: 115000,
              days_1_30: 230000,
              days_31_60: 0,
              days_61_90: 0,
              days_90_plus: 0,
            },
            suppliers: [
              {
                supplier_id: 's1',
                name: 'Rectron',
                total_minor: 345000,
                invoices: 2,
                oldest_days_late: 12,
                buckets: {
                  current: 115000,
                  days_1_30: 230000,
                  days_31_60: 0,
                  days_61_90: 0,
                  days_90_plus: 0,
                },
              },
            ],
          },
        }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/to-pay', <ToPayPage />)], '/to-pay');
    await user.click(await screen.findByRole('button', { name: 'What we owe each supplier' }));
    const table = await screen.findByRole('table');
    expect(within(table).getByRole('columnheader', { name: '1–30 days late' })).toBeTruthy();
    expect(within(table).getByRole('rowheader', { name: /Rectron/ })).toBeTruthy();
    expect(within(table).getAllByText('R 3 450.00')).toHaveLength(2);
  });
});

describe('a bank batch', () => {
  it('downloads the file, then marks it sent to the bank', async () => {
    vi.stubGlobal(
      'URL',
      Object.assign(URL, { createObjectURL: () => 'blob:x', revokeObjectURL: () => undefined }),
    );
    let current = batch();
    mockApi({
      'GET /purchasing/payment-batches/b1': () => json({ data: current }),
      'GET /purchasing/payment-batches/b1/bank-file.csv': () =>
        new Response('Beneficiary name\n', {
          headers: { 'Content-Disposition': 'attachment; filename="Bank payments PB-0001.csv"' },
        }),
      'POST /purchasing/payment-batches/b1/sent': () => {
        current = batch({
          status: 'sent',
          status_words: 'Sent to the bank',
          can_change: false,
          can_mark_paid: true,
        });
        return json({ data: current });
      },
    });
    const user = userEvent.setup();
    renderRoutes([at('/to-pay/batches/:batchId', <PaymentBatchPage />)], '/to-pay/batches/b1');
    await screen.findByRole('heading', { name: /Bank batch PB-0001/ });
    expect(screen.getByRole('listitem', { current: 'step' }).textContent).toContain(
      'Download the bank file',
    );
    await user.click(screen.getByRole('button', { name: /Download bank file/ }));
    await waitFor(() =>
      expect(screen.getByRole('listitem', { current: 'step' }).textContent).toContain('Upload it'),
    );
    await user.click(screen.getByRole('button', { name: 'Mark sent to bank' }));
    expect(await screen.findByRole('button', { name: 'Mark paid' })).toBeTruthy();
  });

  it('marks it paid, leaving out what the bank did not pay, and shows a problem in plain words', async () => {
    let body: Record<string, unknown> | undefined;
    const sent = batch({
      status: 'sent',
      status_words: 'Sent to the bank',
      can_change: false,
      can_mark_paid: true,
      invoice_count: 2,
      invoices: [
        ...batch().invoices,
        { ...batch().invoices[0]!, invoice_id: 'i9', invoice_number: 'INV-9', amount_minor: 50000 },
      ],
    });
    mockApi({
      'GET /purchasing/payment-batches/b1': () => json({ data: sent }),
      'POST /purchasing/payment-batches/b1/paid': async (r) => {
        body = (await r.json()) as Record<string, unknown>;
        return json({
          data: { ...sent, status: 'paid', status_words: 'Paid', paid_on: '2027-01-04' },
        });
      },
    });
    const user = userEvent.setup();
    renderRoutes([at('/to-pay/batches/:batchId', <PaymentBatchPage />)], '/to-pay/batches/b1');
    await user.click(await screen.findByRole('button', { name: 'Mark paid' }));
    const form = screen.getByRole('form', { name: 'Mark paid' });
    await user.click(
      within(form).getByRole('checkbox', { name: 'The bank didn’t pay some of them' }),
    );
    await user.click(within(form).getByRole('checkbox', { name: /INV-9/ }));
    await user.type(within(form).getByRole('textbox', { name: /Bank reference/ }), 'FNB 1');
    await user.click(within(form).getByRole('button', { name: 'Mark paid · R 2 300.00' }));
    await waitFor(() =>
      expect(body).toMatchObject({ reference: 'FNB 1', not_paid_invoice_ids: ['i9'] }),
    );
  });

  it('says what to fix when bank details changed', async () => {
    mockApi({
      'GET /purchasing/payment-batches/b1': () =>
        json({
          data: batch({
            can_download: false,
            can_send: false,
            problems: ['New bank details are waiting to be checked. Take this invoice out.'],
          }),
        }),
    });
    renderRoutes([at('/to-pay/batches/:batchId', <PaymentBatchPage />)], '/to-pay/batches/b1');
    expect((await screen.findByRole('alert')).textContent).toContain('Fix this before paying');
    expect(screen.getByRole('button', { name: /Download bank file/ })).toHaveProperty(
      'disabled',
      true,
    );
  });
});
