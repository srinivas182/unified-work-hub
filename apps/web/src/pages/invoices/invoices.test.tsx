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
      (within(dialog).getByRole('button', { name: 'Yes, make it final' }) as HTMLButtonElement)
        .disabled,
    ).toBe(true);

    await user.type(within(paper).getByRole('textbox', { name: 'Address' }), '1 Mahalefele Road');
    await user.click(within(dialog).getByRole('button', { name: 'Yes, make it final' }));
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
