import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { EInvoicingView } from './EInvoicingView';

afterEach(() => vi.unstubAllGlobals());

const data = (days: number) => ({
  days,
  total: 4,
  ready: days === 90 ? 2 : 4,
  percent: days === 90 ? 50 : 100,
  fixes:
    days === 90
      ? [
          {
            field: 'buyer_reference',
            label: 'The client’s order number or email',
            fix: 'Add the client’s order number or reference, or their email.',
            count: 2,
            invoices: [{ id: 'i3', number: 'EKA-INV0003' }],
          },
        ]
      : [],
  sars: {
    status: 'not-final',
    summary: 'Not required yet. SARS is finalising its rules.',
    checked_on: '2026-12-25',
    link: 'https://www.sars.gov.za/',
  },
  standard: 'Peppol BIS Billing 3.0 (EN 16931), UBL 2.1',
});

describe('E-invoicing readiness', () => {
  it('shows where SARS stands, how ready invoices are, and what to fix', async () => {
    mockApi({
      'GET /billing/e-invoicing': (r) =>
        json({ data: data(Number(new URL(r.url).searchParams.get('days'))) }),
    });
    renderRoutes([at('/invoices', <EInvoicingView companyId="c1" />)], '/invoices');
    expect(await screen.findByText(/SARS e-invoicing: Not required yet/)).toBeTruthy();
    expect(screen.getByText(/2 of 4 invoices would already be valid e-invoices/)).toBeTruthy();
    expect(screen.getByRole('link', { name: 'EKA-INV0003' })).toHaveAttribute(
      'href',
      '/invoices/i3',
    );
    await userEvent.selectOptions(screen.getByLabelText('Period'), '365');
    expect(await screen.findByText(/Every invoice has what an e-invoice needs/)).toBeTruthy();
  });
});
