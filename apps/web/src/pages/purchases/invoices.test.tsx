import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { InvoiceCheckPage } from './InvoiceCheckPage';

afterEach(() => vi.unstubAllGlobals());

const invoice = (over: Record<string, unknown> = {}) => ({
  id: 'si1',
  reference: 'SI-ABC123',
  status: 'to_check',
  source: 'email',
  company_id: null,
  company: null,
  routed_by: null,
  from: { email: 'accounts@rectron.example', name: 'Rectron Accounts', subject: 'Invoice' },
  supplier: null,
  supplier_name: 'Rectron',
  supplier_vat_number: '4987654321',
  invoice_number: 'INV-77812',
  invoice_date: '2026-12-20',
  due_date: null,
  order_number_seen: 'PO-0009',
  vat_charged: true,
  subtotal_minor: 100000,
  vat_minor: 15000,
  total_minor: 120000,
  read_by_ai: ['supplier_name', 'invoice_number', 'total_minor'],
  looks_like_invoice: true,
  order: null,
  order_choices: [],
  file: { name: 'INV-77812.pdf', mime: 'application/pdf', url: '#', shows_inline: false },
  messages: [],
  companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }],
  confirmed_at: null,
  rejected_reason: null,
  can_edit: true,
  can_write: true,
  received_at: '2026-12-23T08:00:00Z',
  lock_version: 2,
  ...over,
});

describe('checking a supplier invoice', () => {
  it('marks what the AI read, warns when sums don’t add up, and needs the company before confirming', async () => {
    let patched: Record<string, unknown> | undefined;
    mockApi({
      'GET /purchasing/supplier-invoices/si1': () => json({ data: invoice() }),
      'PATCH /purchasing/supplier-invoices/si1': async (r) => {
        patched = (await r.json()) as Record<string, unknown>;
        return json({
          data: invoice({ company_id: 'c1', company: 'Ekasi iT Solutions', total_minor: 115000 }),
        });
      },
      'POST /purchasing/supplier-invoices/si1/confirm': () =>
        json({
          data: invoice({
            status: 'confirmed',
            company_id: 'c1',
            company: 'Ekasi iT Solutions',
            can_edit: false,
          }),
        }),
    });
    const user = userEvent.setup();
    renderRoutes(
      [at('/purchases/invoices/:invoiceId', <InvoiceCheckPage />)],
      '/purchases/invoices/si1',
    );
    await screen.findByRole('heading', { name: /Rectron · INV-77812/ });
    expect(screen.getAllByTitle('Read by the AI: check it')).toHaveLength(3);
    expect(screen.getByRole('alert').textContent).toContain('R 1 150.00, not R 1 200.00');
    const confirm = screen.getByRole('button', { name: /confirm/ });
    expect(confirm).toHaveProperty('disabled', true);
    await user.selectOptions(screen.getByRole('combobox', { name: 'Company' }), 'c1');
    const total = screen.getByRole('textbox', { name: /Total \(R\)/ });
    await user.clear(total);
    await user.type(total, '1150');
    await user.click(screen.getByRole('button', { name: /confirm/ }));
    expect(await screen.findByText(/Confirmed. Its VAT is in the VAT summary/)).toBeTruthy();
    await waitFor(() =>
      expect(patched).toMatchObject({
        company_id: 'c1',
        total_minor: 115000,
        subtotal_minor: 100000,
        vat_minor: 15000,
      }),
    );
  });
});
