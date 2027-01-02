import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { documentTitle, invoiceLabel, lastTwoMonths } from '../../lib/invoices';
import { InvoiceEditor } from './InvoiceEditor';
import { InvoicesPage } from './InvoicesPage';

afterEach(() => vi.unstubAllGlobals());

const me = {
  user: { id: 'u1', name: 'Sipho' },
  workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }] },
  memberships: [],
  permissions: {
    owner: false,
    group: [],
    companies: { c1: ['billing.quote.view', 'billing.quote.manage'] },
    guest_company_ids: [],
  },
};

const company = {
  company_id: 'c1',
  company_name: 'Ekasi iT Solutions',
  logo_url: null,
  color: '#0E9F8E',
  legal_name: 'Ekasi iT Solutions (Pty) Ltd',
  registration_number: null,
  vat_registered: true,
  vat_number: '4123456789',
  vat_rate_bp: 1500,
  address: '12 Vilakazi Street',
  email: null,
  phone: null,
  quote_prefix: 'Q-',
  quote_valid_days: 30,
  quote_terms: null,
  prices_include_vat: false,
  quote_approval_from_minor: null,
  invoice_prefix: 'EKA-INV',
  credit_prefix: 'EKA-CN',
  invoice_due_days: 14,
  invoice_terms: null,
  bank_details: 'FNB 62000000000',
  reminders_on: true,
  reminder_days: [-3, 0, 7, 14],
  can_change: true,
};

const invoice = (over: Record<string, unknown> = {}) => ({
  id: 'i1',
  company_id: 'c1',
  kind: 'invoice',
  number: null,
  status: 'draft',
  client_id: null,
  client_name: null,
  deal_id: null,
  quote_id: 'q1',
  quote_number: 'Q-0007',
  bill_to: { name: 'Orlando Clinic', email: null, phone: null, address: null, vat_number: null },
  title: 'Wi-Fi',
  issued_on: '2026-12-23',
  due_on: '2027-01-06',
  prices_include_vat: false,
  vat_registered: true,
  currency: 'ZAR',
  notes: null,
  terms: null,
  credit_reason: null,
  credited_invoice: null,
  credit_notes: [],
  credited_minor: 0,
  balance_minor: 575000,
  paid_minor: 0,
  payments: [],
  reminders: [],
  next_reminder_at: null,
  full_tax_invoice: true,
  lines: [
    {
      id: 'l1',
      kind: 'item',
      description: 'Access points',
      item_id: null,
      quantity_milli: 1000,
      unit: null,
      unit_price_minor: 500000,
      discount_bp: 0,
      vat_code: 'standard',
      vat_rate_bp: 1500,
      net_minor: 500000,
      vat_minor: 75000,
      total_minor: 575000,
    },
  ],
  totals: { subtotal_minor: 500000, vat_minor: 75000, total_minor: 575000, by_code: [] },
  lock_version: 2,
  issued_at: null,
  updated_at: null,
  company,
  can_manage: true,
  ...over,
});

describe('invoice helpers', () => {
  it('names documents and statuses the SARS way', () => {
    expect(documentTitle('invoice', true)).toBe('TAX INVOICE');
    expect(documentTitle('invoice', false)).toBe('INVOICE');
    expect(documentTitle('credit_note', true)).toBe('CREDIT NOTE');
    expect(
      invoiceLabel({
        kind: 'invoice',
        status: 'issued',
        overdue: true,
        total_minor: 100,
        credited_minor: 0,
      }),
    ).toBe('Overdue');
    expect(
      invoiceLabel({
        kind: 'invoice',
        status: 'issued',
        overdue: true,
        total_minor: 100,
        credited_minor: 100,
      }),
    ).toBe('Credited');
    expect(lastTwoMonths(new Date(2026, 11, 23))).toEqual({ from: '2026-10-01', to: '2026-11-30' });
  });
});

describe('the invoice page', () => {
  it('asks for the client’s address before issuing a tax invoice over R5 000, then issues it', async () => {
    let issued = false;
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /billing/invoices/i1': () => json({ data: invoice() }),
      'PUT /billing/invoices/i1': async (r) => {
        const body = (await r.json()) as { bill_to: Record<string, string> };
        return json({
          data: invoice({ bill_to: { ...invoice().bill_to, ...body.bill_to }, lock_version: 3 }),
        });
      },
      'POST /billing/invoices/i1/issue': () => {
        issued = true;
        return json({
          data: invoice({
            status: 'issued',
            number: 'EKA-INV0001',
            bill_to: { ...invoice().bill_to, address: '1 Mahalefele Road' },
          }),
        });
      },
    });
    const user = userEvent.setup();
    renderRoutes([at('/invoices/:invoiceId', <InvoiceEditor />)], '/invoices/i1');
    const paper = await screen.findByRole('article', { name: 'Invoice draft' });
    expect(within(paper).getByText('TAX INVOICE')).toBeTruthy();
    expect(within(paper).getByText('From quote Q-0007')).toBeTruthy();
    await user.click(screen.getByRole('button', { name: 'Issue invoice' }));
    const dialog = screen.getByRole('dialog', { name: 'Issue this invoice' });
    expect(within(dialog).getByText(/needs the client’s address/)).toBeTruthy();
    expect(
      (within(dialog).getByRole('button', { name: 'Issue it' }) as HTMLButtonElement).disabled,
    ).toBe(true);

    await user.type(within(paper).getByRole('textbox', { name: 'Address' }), '1 Mahalefele Road');
    await user.click(within(dialog).getByRole('button', { name: 'Issue it' }));
    await waitFor(() => expect(issued).toBe(true));
    expect(await screen.findByRole('article', { name: 'Invoice EKA-INV0001' })).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Credit note' })).toBeTruthy();
  });

  it('starts a credit note from an issued invoice', async () => {
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /billing/invoices/i1': () =>
        json({ data: invoice({ status: 'issued', number: 'EKA-INV0001' }) }),
      'POST /billing/invoices/i1/credit': () =>
        json(
          {
            data: invoice({
              id: 'cn1',
              kind: 'credit_note',
              due_on: null,
              credited_invoice: { id: 'i1', number: 'EKA-INV0001', total_minor: 575000 },
            }),
          },
          201,
        ),
      'GET /billing/invoices/cn1': () =>
        json({
          data: invoice({
            id: 'cn1',
            kind: 'credit_note',
            due_on: null,
            credited_invoice: { id: 'i1', number: 'EKA-INV0001', total_minor: 575000 },
          }),
        }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/invoices/:invoiceId', <InvoiceEditor />)], '/invoices/i1');
    await user.click(await screen.findByRole('button', { name: 'Credit note' }));
    const paper = await screen.findByRole('article', { name: 'Credit note draft' });
    expect(within(paper).getByText('CREDIT NOTE')).toBeTruthy();
    expect(within(paper).getByText('For invoice EKA-INV0001')).toBeTruthy();
    expect(within(paper).getByRole('textbox', { name: 'Reason for the credit' })).toBeTruthy();
  });
});

describe('the invoices list', () => {
  it('shows overdue invoices and the VAT summary for a period', async () => {
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /billing/invoices': () =>
        json({
          data: {
            can_manage: true,
            invoices: [
              {
                id: 'i1',
                kind: 'invoice',
                number: 'EKA-INV0001',
                status: 'issued',
                title: 'Wi-Fi',
                bill_to_name: 'Orlando Clinic',
                client_id: null,
                issued_on: '2026-11-01',
                due_on: '2026-11-15',
                total_minor: 575000,
                credited_minor: 0,
                overdue: true,
              },
            ],
          },
        }),
      'GET /billing/vat-summary': () =>
        json({
          data: {
            from: '2026-10-01',
            to: '2026-11-30',
            by_code: [{ vat_code: 'standard', net_minor: 500000, vat_minor: 75000 }],
            totals: { net_minor: 500000, vat_minor: 75000, total_minor: 575000 },
            documents: [
              {
                id: 'i1',
                kind: 'invoice',
                number: 'EKA-INV0001',
                issued_on: '2026-11-01',
                client: 'Orlando Clinic',
                client_vat_number: null,
                net_minor: 500000,
                vat_minor: 75000,
                total_minor: 575000,
              },
            ],
          },
        }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/invoices', <InvoicesPage />)], '/invoices');
    expect(await screen.findByText('Overdue')).toBeTruthy();
    await user.click(screen.getByRole('tab', { name: 'VAT summary' }));
    expect(await screen.findByText('Standard rated (15%)')).toBeTruthy();
    expect(screen.getAllByText('R 750.00').length).toBeGreaterThan(0);
    expect(screen.getByRole('link', { name: /Download CSV/ }).getAttribute('href')).toContain(
      'format=csv',
    );
  });
});

describe('repeating and deposit invoices (Batch C)', () => {
  const repeat = (over: Record<string, unknown> = {}) => ({
    id: 'r1',
    company_id: 'c1',
    source_invoice_id: 'i1',
    source_number: 'EKA-INV0001',
    client_name: 'Orlando Clinic',
    bill_to_name: 'Orlando Clinic',
    title: 'Monthly support',
    total_minor: 287500,
    frequency: 'monthly',
    day_of_month: 31,
    starts_on: '2030-01-31',
    ends_on: null,
    max_count: null,
    mode: 'issue',
    send_email: true,
    email_to: 'accounts@orlandoclinic.co.za',
    due_days: 14,
    status: 'active',
    next_on: '2030-02-28',
    made_count: 1,
    problem: null,
    recent: [
      {
        period_on: '2030-01-31',
        invoice_id: 'i9',
        number: 'EKA-INV0009',
        outcome: 'issued',
        note: null,
      },
    ],
    lock_version: 1,
    can_manage: true,
    ...over,
  });

  it('repeats an invoice on the 31st, saying plainly what will happen in shorter months', async () => {
    let sent: Record<string, unknown> | undefined;
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /billing/invoices/i1': () =>
        json({
          data: invoice({
            status: 'issued',
            number: 'EKA-INV0001',
            bill_to: { ...invoice().bill_to, email: 'accounts@orlandoclinic.co.za' },
          }),
        }),
      'POST /billing/invoices/i1/repeat': async (r) => {
        sent = (await r.json()) as Record<string, unknown>;
        return json({ data: repeat() }, 201);
      },
    });
    const user = userEvent.setup();
    renderRoutes([at('/invoices/:invoiceId', <InvoiceEditor />)], '/invoices/i1');
    await user.click(await screen.findByRole('button', { name: 'Repeat' }));
    const dialog = screen.getByRole('dialog', { name: 'Repeat this invoice' });
    const first = within(dialog).getByLabelText('First invoice on');
    await user.clear(first);
    await user.type(first, '2030-01-31');
    expect(
      within(dialog).getByText(/On the 31st of every month \(the last day in shorter months\)/),
    ).toBeTruthy();
    expect(within(dialog).getByText(/emailed to accounts@orlandoclinic.co.za/)).toBeTruthy();
    await user.click(within(dialog).getByRole('button', { name: 'Start repeating' }));
    await waitFor(() => expect(sent).toBeDefined());
    expect(sent).toMatchObject({
      frequency: 'monthly',
      starts_on: '2030-01-31',
      day_of_month: 31,
      mode: 'issue',
      send_email: true,
      email_to: 'accounts@orlandoclinic.co.za',
      ends_on: null,
    });
    expect(await screen.findByRole('link', { name: /Repeats · next 28 Feb 2030/ })).toBeTruthy();
  });

  it('lists repeating invoices with the next date, and pauses one', async () => {
    let paused = false;
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /billing/invoices': () => json({ data: { invoices: [], can_manage: true } }),
      'GET /billing/repeats': () =>
        json({
          data: {
            repeats: [repeat(paused ? { status: 'paused', next_on: null } : {})],
            can_manage: true,
          },
        }),
      'POST /billing/repeats/r1/pause': () => {
        paused = true;
        return json({ data: repeat({ status: 'paused', next_on: null }) });
      },
    });
    const user = userEvent.setup();
    renderRoutes([at('/invoices', <InvoicesPage />)], '/invoices?view=repeat');
    expect(await screen.findByText('28 Feb 2030')).toBeTruthy();
    expect(screen.getByRole('link', { name: 'EKA-INV0009' })).toBeTruthy();
    await user.click(screen.getByRole('button', { name: 'Pause' }));
    expect(await screen.findByText(/nothing is made until you resume it/)).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Resume' })).toBeTruthy();
  });

  it('shows the deposit taken off the final invoice, and never sends it back as a line', async () => {
    let body: { lines: unknown[] } | undefined;
    const less = {
      id: 'l2',
      kind: 'item',
      description: 'Less deposit paid (EKA-INV0004)',
      item_id: null,
      quantity_milli: 1000,
      unit: null,
      unit_price_minor: -287500,
      discount_bp: 0,
      vat_code: 'standard',
      vat_rate_bp: 1500,
      net_minor: -250000,
      vat_minor: -37500,
      total_minor: -287500,
      deposit_invoice_id: 'd1',
    };
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /billing/invoices/i1': () =>
        json({ data: invoice({ lines: [...invoice().lines, less] }) }),
      'PUT /billing/invoices/i1': async (r) => {
        body = (await r.json()) as { lines: unknown[] };
        return json({ data: invoice({ lines: [...invoice().lines, less], lock_version: 3 }) });
      },
    });
    const user = userEvent.setup();
    renderRoutes([at('/invoices/:invoiceId', <InvoiceEditor />)], '/invoices/i1');
    const taken = await screen.findByRole('list', { name: 'Deposits taken off' });
    expect(
      within(taken).getByRole('link', { name: 'Less deposit paid (EKA-INV0004)' }),
    ).toBeTruthy();
    const paper = screen.getByRole('article', { name: 'Invoice draft' });
    expect(within(paper).getAllByText('R 2 875.00').length).toBeGreaterThan(0); // R 5 750 less R 2 875
    await user.type(within(paper).getByRole('textbox', { name: 'Address' }), 'x');
    await waitFor(() => expect(body).toBeDefined(), { timeout: 3000 });
    expect(body!.lines).toHaveLength(1);
  });
});
