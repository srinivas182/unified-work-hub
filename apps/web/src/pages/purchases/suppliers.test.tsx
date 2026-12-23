import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { SupplierPortalOrderPage, SupplierPortalPage } from './SupplierPortalPage';
import { SuppliersTab } from './SuppliersTab';

afterEach(() => vi.unstubAllGlobals());

const token = 't'.repeat(48);
const order = {
  id: 'o1',
  number: 'EKA-PO0001',
  company: 'Ekasi iT Solutions',
  status: 'sent',
  title: 'Cable',
  deliver_to: '12 Vilakazi Street',
  expected_on: '2027-01-08',
  terms: null,
  notes: null,
  prices_include_vat: true,
  vat_registered: true,
  lines: [
    {
      description: 'Cat6 cable',
      quantity_milli: 2000,
      unit: null,
      unit_price_minor: 189900,
      total_minor: 379800,
      received_milli: 0,
    },
  ],
  totals: { subtotal_minor: 330261, vat_minor: 49539, total_minor: 379800 },
  answer: null,
  answered_at: null,
  promised_on: null,
  answer_note: null,
  can_answer: true,
  messages: [],
};

describe('the supplier portal', () => {
  it('shows every order from the group and what needs an answer', async () => {
    mockApi({
      [`GET /supplier-links/${token}`]: () =>
        json({
          data: {
            group: 'Gatsheni Holdings',
            supplier: {
              name: 'Builders Warehouse',
              contact_name: null,
              email: null,
              phone: null,
              address: null,
              vat_number: null,
              registration_number: null,
              bbbee_level: null,
            },
            orders: [
              {
                id: 'o1',
                number: 'EKA-PO0001',
                company: 'Ekasi iT Solutions',
                status: 'sent',
                total_minor: 379800,
                sent_at: null,
                expected_on: '2027-01-08',
                answer: null,
                needs_answer: true,
              },
              {
                id: 'o2',
                number: 'PO-0001',
                company: 'Julocode',
                status: 'sent',
                total_minor: 99900,
                sent_at: null,
                expected_on: null,
                answer: 'accepted',
                needs_answer: false,
              },
            ],
            documents: [],
            document_status: { bbbee: 'missing', tax_clearance: 'expiring' },
          },
        }),
    });
    renderRoutes([at('/s/:token', <SupplierPortalPage />)], `/s/${token}`);
    expect(await screen.findByText('1 order needs your answer.')).toBeTruthy();
    expect(screen.getByText('EKA-PO0001 · Ekasi iT Solutions')).toBeTruthy();
    expect(screen.getByText('PO-0001 · Julocode')).toBeTruthy();
    expect(screen.getByText('Tax clearance: Runs out soon')).toBeTruthy();
  });

  it('accepts an order with a delivery date, and needs a reason to decline', async () => {
    let sent: Record<string, unknown> | undefined;
    mockApi({
      [`GET /supplier-links/${token}/orders/o1`]: () => json({ data: order }),
      [`POST /supplier-links/${token}/orders/o1/answer`]: async (r) => {
        sent = (await r.json()) as Record<string, unknown>;
        return json({ data: { ...order, answer: 'accepted', promised_on: '2027-01-06' } });
      },
    });
    const user = userEvent.setup();
    renderRoutes(
      [at('/s/:token/orders/:orderId', <SupplierPortalOrderPage />)],
      `/s/${token}/orders/o1`,
    );
    await screen.findByRole('heading', { name: 'Can you fill this order?' });
    await user.click(screen.getByRole('button', { name: 'We can’t fill it' }));
    expect(screen.getByRole('button', { name: 'Decline the order' })).toHaveProperty(
      'disabled',
      true,
    );
    await user.click(screen.getByRole('button', { name: 'Back' }));
    await user.type(screen.getByRole('textbox', { name: 'Your name' }), 'Pieter');
    await user.click(screen.getByRole('button', { name: /Accept the order/ }));
    expect(
      await screen.findByText(/You accepted this order and will deliver by 6 January/),
    ).toBeTruthy();
    expect(sent).toMatchObject({ accept: true, name: 'Pieter' });
  });
});

describe('adding a supplier', () => {
  it('points to the supplier that already exists', async () => {
    mockApi({
      'GET /purchasing/suppliers': () => json({ data: { suppliers: [], can_manage: true } }),
      'POST /purchasing/suppliers': () =>
        json(
          {
            type: 'https://docs.unifiedworkhub.app/problems/duplicate',
            status: 409,
            title: 'Already a supplier',
            detail: 'x',
            existing: { id: 's1', name: 'Builders Warehouse' },
          },
          409,
        ),
    });
    const user = userEvent.setup();
    renderRoutes([at('/purchases', <SuppliersTab />)], '/purchases');
    await user.click(await screen.findByRole('button', { name: /Add a supplier/ }));
    await user.type(screen.getByRole('textbox', { name: 'Name' }), 'Builders');
    await user.click(screen.getByRole('button', { name: 'Add supplier' }));
    await waitFor(() =>
      expect(screen.getByRole('link', { name: 'Builders Warehouse' })).toBeTruthy(),
    );
    expect(screen.getByRole('button', { name: 'Add anyway' })).toBeTruthy();
  });
});
