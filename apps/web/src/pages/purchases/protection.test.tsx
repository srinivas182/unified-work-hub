import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { BankSection } from './BankSection';
import { InvoiceCheckPage } from './InvoiceCheckPage';

afterEach(() => vi.unstubAllGlobals());

const supplier = (pending: Record<string, unknown>) =>
  ({
    id: 's1',
    name: 'Rectron',
    can_manage: true,
    bank: {
      current: null,
      history: [],
      pending: {
        id: 'b1',
        status: 'pending',
        bank: 'FNB',
        account_holder: 'Rectron',
        account_ending: '1234',
        requested_via: 'portal',
        requested_by: 'Pieter',
        requested_at: '2026-12-23T08:00:00Z',
        number_to_phone: '011 203 1000',
        ...pending,
      },
    },
  }) as never;

describe('checking a bank change', () => {
  it('needs the call before confirming, on the number on file', async () => {
    let sent: Record<string, unknown> | undefined;
    mockApi({
      'POST /purchasing/bank-accounts/b1/verify': async (r) => {
        sent = (await r.json()) as Record<string, unknown>;
        return json({ data: {} });
      },
    });
    const done = vi.fn();
    const user = userEvent.setup();
    renderRoutes(
      [at('/x', <BankSection supplier={supplier({ asked_by_me: false })} onChange={done} />)],
      '/x',
    );
    expect(
      screen.getByText(/Phone Rectron on 011 203 1000: the number on file before this request/),
    ).toBeTruthy();
    const confirm = screen.getByRole('button', { name: /They confirmed it/ });
    expect(confirm).toHaveProperty('disabled', true);
    await user.click(screen.getByRole('checkbox'));
    await user.click(confirm);
    await waitFor(() => expect(done).toHaveBeenCalled());
    expect(sent).toMatchObject({ phoned: true });
  });

  it('tells whoever asked that someone else must check', () => {
    renderRoutes(
      [
        at(
          '/x',
          <BankSection supplier={supplier({ asked_by_me: true })} onChange={() => undefined} />,
        ),
      ],
      '/x',
    );
    expect(screen.getByText(/someone else must phone the supplier/)).toBeTruthy();
    expect(screen.queryByRole('button', { name: /They confirmed it/ })).toBeNull();
  });
});

describe('invoice checks', () => {
  it('needs a reason for each warning and sends it with the confirmation', async () => {
    const inv = {
      id: 'si1',
      reference: 'SI-ABC123',
      status: 'to_check',
      source: 'email',
      company_id: 'c1',
      company: 'Ekasi',
      routed_by: 'order',
      from: { email: 'a@b.example', name: 'Rectron', subject: null },
      supplier: { id: 's1', name: 'Rectron' },
      supplier_name: 'Rectron',
      supplier_vat_number: null,
      invoice_number: 'INV-1',
      invoice_date: '2026-12-20',
      due_date: null,
      order_number_seen: 'PO-0001',
      vat_charged: true,
      subtotal_minor: 100000,
      vat_minor: 15000,
      total_minor: 115000,
      read_by_ai: [],
      looks_like_invoice: true,
      order: {
        id: 'o1',
        number: 'PO-0001',
        total_minor: 115000,
        received_minor: 57500,
        status: 'part_received',
      },
      order_choices: [],
      file: { name: 'x.pdf', mime: 'application/pdf', url: '#', shows_inline: false },
      messages: [],
      companies: [{ id: 'c1', name: 'Ekasi' }],
      confirmed_at: null,
      rejected_reason: null,
      can_edit: true,
      can_write: true,
      received_at: '2026-12-23T08:00:00Z',
      lock_version: 2,
      payment_hold: true,
      checks: [
        {
          check: 'not_received',
          level: 'warn',
          words:
            'More than has arrived: R 575.00 of goods arrived on PO-0001, R 1 150.00 invoiced.',
        },
      ],
    };
    let reasons: unknown;
    mockApi({
      'GET /purchasing/supplier-invoices/si1': () => json({ data: inv }),
      'PATCH /purchasing/supplier-invoices/si1': () => json({ data: inv }),
      'POST /purchasing/supplier-invoices/si1/confirm': async (r) => {
        reasons = ((await r.json()) as { reasons: unknown }).reasons;
        return json({ data: { ...inv, status: 'confirmed', can_edit: false, checks: [] } });
      },
    });
    const user = userEvent.setup();
    renderRoutes(
      [at('/purchases/invoices/:invoiceId', <InvoiceCheckPage />)],
      '/purchases/invoices/si1',
    );
    expect(await screen.findByText(/Don’t pay yet/)).toBeTruthy();
    const confirm = screen.getByRole('button', { name: /confirm/ });
    expect(confirm).toHaveProperty('disabled', true);
    await user.type(
      screen.getByRole('textbox', { name: /Why it’s fine: More than has arrived/ }),
      'Second laptop due Friday',
    );
    await user.click(screen.getByRole('button', { name: /confirm/ }));
    await waitFor(() => expect(reasons).toEqual({ not_received: 'Second laptop due Friday' }));
  });
});
