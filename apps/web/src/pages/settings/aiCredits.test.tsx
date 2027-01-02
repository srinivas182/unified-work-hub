import { describe, expect, it, vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { AiCreditsCard } from './AiCreditsCard';

vi.mock('../../lib/jobs', () => ({
  getJson: vi.fn(async () => ({
    data: {
      included: 550,
      used: 120,
      bought: 500,
      left: 930,
      resets_on: '2027-02-01',
      packs: [
        { credits: 500, price_minor: 9900, total_minor: 11385 },
        { credits: 2000, price_minor: 34900, total_minor: 40135 },
      ],
      can_buy: true,
    },
  })),
}));

describe('AI credits card (R2)', () => {
  it('shows what is left, this month’s use, bought credits and packs to buy', async () => {
    render(
      <QueryClientProvider client={new QueryClient()}>
        <AiCreditsCard />
      </QueryClientProvider>,
    );
    expect(await screen.findByText('930')).toBeInTheDocument();
    expect(screen.getByText(/120 of 550 used \(430 left\)/)).toBeInTheDocument();
    expect(screen.getByText(/500 bought credits left/)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Buy 500 for R 113.85/ })).toBeInTheDocument();
    expect(screen.getByRole('progressbar')).toHaveAttribute('aria-valuenow', '22');
  });
});
