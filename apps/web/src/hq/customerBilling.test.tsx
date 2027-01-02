import { describe, expect, it, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { CustomerBillingCard } from './CustomerBillingCard';

vi.mock('./client', () => ({
  money: (m: number) => `R ${(m / 100).toFixed(2)}`,
  hq: vi.fn(async () => ({
    data: {
      status: 'past_due',
      package: 'Business',
      seats: 11,
      next_charge_on: '2027-02-01',
      cancel_at_period_end: false,
      past_due_since: '2027-01-02',
      method: 'card',
      card: 'Visa •••• 4242, expires 01/27',
      card_expires_on: '2027-01-31',
      debit_order: null,
      email: 'muzi@example.co.za',
      owing: {
        number: 'UWH-0004',
        total: 438900,
        attempts: 1,
        next_attempt_on: '2027-01-03',
        failure: 'The bank declined it.',
        confirming: false,
      },
      invoices: [
        {
          id: '1',
          number: 'UWH-0003',
          date: '2026-12-01',
          kind: 'renewal',
          total: 438900,
          refunded: 5000,
          state: 'part_refunded',
          failure: null,
        },
        {
          id: '2',
          number: 'UWH-0002',
          date: '2026-11-01',
          kind: 'renewal',
          total: 438900,
          refunded: 0,
          state: 'chargeback',
          failure: null,
        },
      ],
    },
  })),
}));

describe('HQ customer billing card (R1)', () => {
  it('shows how they pay, the failed try with the next one, refunds and chargebacks', async () => {
    render(
      <QueryClientProvider client={new QueryClient()}>
        <CustomerBillingCard groupId="g" />
      </QueryClientProvider>,
    );
    expect(await screen.findByText(/Visa •••• 4242/)).toBeInTheDocument();
    expect(screen.getByText(/expires before the next charge/)).toBeInTheDocument();
    expect(screen.getByText(/not paid after 1 try: The bank declined it/)).toBeInTheDocument();
    expect(screen.getByText('Part refunded')).toBeInTheDocument();
    expect(screen.getByText('R 50.00 refunded')).toBeInTheDocument();
    expect(screen.getByText('Chargeback')).toBeInTheDocument();
  });
});
