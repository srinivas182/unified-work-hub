import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { invoiceLabel } from '../../lib/invoices';
import { InvoicesPage } from './InvoicesPage';
import { PublicInvoicePage } from './PublicInvoicePage';
import { PaymentPanel } from './PaymentPanel';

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

const invoice = (over: Record<string, unknown> = {}) =>
  ({
    id: 'i1',
    company_id: 'c1',
    kind: 'invoice',
    number: 'INV-0001',
    status: 'issued',
    client_id: null,
    client_name: null,
    deal_id: null,
    quote_id: null,
    quote_number: null,
    bill_to: {
      name: 'Orlando Clinic',
      email: 'a@b.co.za',
      phone: null,
      address: 'x',
      vat_number: null,
    },
    title: null,
    issued_on: '2026-12-01',
    due_on: '2026-12-15',
    prices_include_vat: false,
    vat_registered: true,
    currency: 'ZAR',
    notes: null,
    terms: null,
    credit_reason: null,
    credited_invoice: null,
    credit_notes: [],
    credited_minor: 0,
    balance_minor: 1150000,
    paid_minor: 0,
    payments: [],
    reminders: [],
    next_reminder_at: '2026-12-22T07:00:00Z',
    full_tax_invoice: true,
    lines: [],
    totals: { subtotal_minor: 1000000, vat_minor: 150000, total_minor: 1150000, by_code: [] },
    lock_version: 3,
    issued_at: null,
    updated_at: null,
    company: {},
    can_manage: true,
    ...over,
  }) as never;

describe('money on an invoice', () => {
  it('labels paid and part-paid invoices', () => {
    expect(
      invoiceLabel({
        kind: 'invoice',
        status: 'issued',
        overdue: true,
        total_minor: 100,
        credited_minor: 0,
        paid_minor: 100,
      }),
    ).toBe('Paid');
    expect(
      invoiceLabel({
        kind: 'invoice',
        status: 'issued',
        overdue: false,
        total_minor: 100,
        credited_minor: 0,
        paid_minor: 40,
      }),
    ).toBe('Part paid');
  });

  it('records an EFT payment and shows what’s left', async () => {
    let body: Record<string, unknown> | undefined;
    mockApi({
      'POST /billing/invoices/i1/payments': async (r) => {
        body = (await r.json()) as Record<string, unknown>;
        return json(
          {
            data: invoice({
              balance_minor: 650000,
              paid_minor: 500000,
              payments: [
                {
                  id: 'p1',
                  amount_minor: 500000,
                  method: 'eft',
                  reference: 'FNB 123',
                  received_on: '2026-12-23',
                  online: false,
                  note: null,
                },
              ],
            }),
          },
          201,
        );
      },
    });
    let current = invoice();
    const user = userEvent.setup();
    renderRoutes(
      [at('/x', <PaymentPanel invoice={current} onChange={(i) => (current = i as never)} />)],
      '/x',
    );
    expect(screen.getByRole('heading', { name: /R 11 500.00 still owed/ })).toBeTruthy();
    await user.click(screen.getByRole('button', { name: 'Record a payment' }));
    const form = screen.getByRole('form', { name: 'Record a payment' });
    const amount = within(form).getByRole('textbox', { name: 'Amount (R)' });
    await user.clear(amount);
    await user.type(amount, '5000');
    await user.type(within(form).getByRole('textbox', { name: 'Reference (optional)' }), 'FNB 123');
    await user.click(within(form).getByRole('button', { name: 'Save payment' }));
    await waitFor(() =>
      expect(body).toMatchObject({ amount_minor: 500000, method: 'eft', reference: 'FNB 123' }),
    );
    expect(await screen.findByText('Recorded R 5 000.00.')).toBeTruthy();
  });
});

describe('the client’s invoice page', () => {
  const page = {
    number: 'INV-0001',
    title: 'Wi-Fi',
    issued_on: '2026-12-01',
    due_on: '2026-12-15',
    overdue: true,
    company: {
      name: 'Ekasi iT Solutions (Pty) Ltd',
      logo_url: null,
      color: '#0E9F8E',
      address: null,
      vat_number: '4123456789',
      email: null,
      phone: null,
    },
    bill_to: { name: 'Orlando Clinic', email: null, phone: null, address: null, vat_number: null },
    vat_registered: true,
    vat_rate_bp: 1500,
    prices_include_vat: false,
    lines: [],
    totals: { subtotal_minor: 1000000, vat_minor: 150000, total_minor: 1150000 },
    owed_minor: 1150000,
    paid_minor: 0,
    pay_with: ['paystack', 'payfast'],
    bank_details: 'FNB 62000000000',
    reference: 'INV-0001',
    notes: null,
    terms: null,
  };

  it('asks for an email for Paystack and sends the payer to the provider', async () => {
    let body: Record<string, unknown> | undefined;
    const assign = vi.fn();
    vi.stubGlobal('location', { ...window.location, assign, origin: window.location.origin });
    mockApi({
      'GET /invoice-links/tok': () => json({ data: page }),
      'POST /invoice-links/tok/pay': async (r) => {
        body = (await r.json()) as Record<string, unknown>;
        return json({ data: { url: 'https://checkout.paystack.com/abc' } });
      },
    });
    const user = userEvent.setup();
    renderRoutes([at('/i/:token', <PublicInvoicePage />)], '/i/tok');
    expect(await screen.findByRole('heading', { name: /R 11 500.00 to pay, due/ })).toBeTruthy();
    expect(screen.getByText('INV-0001', { selector: 'strong' })).toBeTruthy();
    await user.type(
      screen.getByRole('textbox', { name: 'Your email, for the receipt' }),
      'thandi@orlandoclinic.co.za',
    );
    await user.click(screen.getByRole('button', { name: 'Pay with Paystack' }));
    await waitFor(() => expect(assign).toHaveBeenCalledWith('https://checkout.paystack.com/abc'));
    expect(body).toEqual({ provider: 'paystack', email: 'thandi@orlandoclinic.co.za' });
  });

  it('offers every connected provider by name and sends the payer to Stripe Checkout', async () => {
    let body: Record<string, unknown> | undefined;
    const assign = vi.fn();
    vi.stubGlobal('location', { ...window.location, assign, origin: window.location.origin });
    mockApi({
      'GET /invoice-links/tok': () =>
        json({
          data: {
            ...page,
            bill_to: { ...page.bill_to, email: 'accounts@orlandoclinic.co.za' },
            pay_with: ['stripe', 'yoco', 'ozow'],
          },
        }),
      'POST /invoice-links/tok/pay': async (r) => {
        body = (await r.json()) as Record<string, unknown>;
        return json({ data: { url: 'https://checkout.stripe.com/c/pay/cs_test_1' } });
      },
    });
    const user = userEvent.setup();
    renderRoutes([at('/i/:token', <PublicInvoicePage />)], '/i/tok');
    expect(await screen.findByRole('button', { name: 'Pay with instant EFT (Ozow)' })).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Pay with card (Yoco)' })).toBeTruthy();
    await user.click(screen.getByRole('button', { name: 'Pay with card (Stripe)' }));
    await waitFor(() =>
      expect(assign).toHaveBeenCalledWith('https://checkout.stripe.com/c/pay/cs_test_1'),
    );
    expect(body).toMatchObject({ provider: 'stripe' });
  });

  it('checks with the provider when the payer comes back', async () => {
    mockApi({
      'GET /invoice-links/tok/returned': () =>
        json({
          data: { ...page, owed_minor: 0, paid_minor: 1150000, pay_with: [], attempt: 'paid' },
        }),
    });
    renderRoutes([at('/i/:token', <PublicInvoicePage />)], '/i/tok?paid=UWH-ABC');
    expect(await screen.findByText(/Paid. Thank you!/)).toBeTruthy();
    expect(screen.queryByRole('button', { name: /Pay with/ })).toBeNull();
  });
});

describe('who owes us', () => {
  it('shows invoices by how late they are and sends a reminder', async () => {
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /billing/receivables': () =>
        json({
          data: {
            buckets: {
              not_due: 0,
              days_1_30: 1150000,
              days_31_60: 0,
              days_61_90: 0,
              days_90_plus: 0,
            },
            total_minor: 1150000,
            can_manage: true,
            clients: [
              {
                key: 'k',
                client_id: null,
                name: 'Orlando Clinic',
                owed_minor: 1150000,
                late_minor: 1150000,
                invoices: 1,
                oldest_days_late: 8,
              },
            ],
            invoices: [
              {
                id: 'i1',
                number: 'INV-0001',
                client_key: 'k',
                client: 'Orlando Clinic',
                due_on: '2026-12-15',
                days_late: 8,
                bucket: 'days_1_30',
                owed_minor: 1150000,
                total_minor: 1150000,
                last_reminder_at: null,
                can_remind: true,
              },
            ],
          },
        }),
      'POST /billing/invoices/i1/remind': () => json({ data: { channel: 'whatsapp' } }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/invoices', <InvoicesPage />)], '/invoices?view=owed');
    const late = await screen.findByRole('region', { name: '1–30 days late' });
    expect(within(late).getByText('8 days late')).toBeTruthy();
    await user.click(within(late).getByRole('button', { name: 'Remind' }));
    expect(await within(late).findByText('Sent on WhatsApp')).toBeTruthy();
  });
});
