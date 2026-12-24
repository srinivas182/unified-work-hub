import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { EInvoicePanel } from './EInvoicePanel';

afterEach(() => vi.unstubAllGlobals());

describe('E-invoice', () => {
  it('lists what is missing in plain words', async () => {
    mockApi({
      'GET /billing/invoices/i1/e-invoice': () =>
        json({
          data: {
            ready: false,
            standard: 'EN 16931 · Peppol BIS Billing 3.0 (UBL 2.1)',
            missing: [
              {
                field: 'buyer_reference',
                fix: 'Add the client’s order number or reference, or their email, so their system can route the invoice.',
              },
            ],
          },
        }),
    });
    renderRoutes([at('/', <EInvoicePanel invoiceId="i1" number={null} version="draft" />)], '/');
    expect(await screen.findByText('Before this can go out as an e-invoice:')).toBeInTheDocument();
    expect(screen.getByText(/order number or reference/)).toBeInTheDocument();
    expect(screen.queryByRole('link', { name: /Download e-invoice/ })).toBeNull();
  });

  it('offers the XML once it is ready', async () => {
    mockApi({
      'GET /billing/invoices/i1/e-invoice': () =>
        json({
          data: {
            ready: true,
            standard: 'EN 16931 · Peppol BIS Billing 3.0 (UBL 2.1)',
            missing: [],
          },
        }),
    });
    renderRoutes(
      [at('/', <EInvoicePanel invoiceId="i1" number="EKA-INV0001" version="issued" />)],
      '/',
    );
    const link = await screen.findByRole('link', { name: /Download e-invoice/ });
    expect(link.getAttribute('href')).toContain('/api/v1/billing/invoices/i1/e-invoice.xml');
    expect(screen.getByText(/Ready as an e-invoice/)).toBeInTheDocument();
  });
});
