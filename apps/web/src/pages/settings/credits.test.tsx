import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { CreditsPage } from './CreditsPage';

afterEach(() => vi.unstubAllGlobals());

const overview = {
  enabled: true,
  can_manage: true,
  min_topup: 10000,
  rates: {
    ZA: { marketing: 85, utility: 22, authentication: 22, service: 22 },
    XX: { marketing: 130, utility: 35, authentication: 35, service: 35 },
  },
  free_service: [{ phone_number_id: '1234567890', used: 312, of: 1000 }],
  wallets: [
    {
      id: 'w0',
      company_id: null,
      name: 'Group inbox',
      balance: 0,
      low_alert: 5000,
      auto_topup: null,
      usage: {},
    },
    {
      id: 'w1',
      company_id: 'c1',
      name: 'Ekasi iT Solutions',
      balance: 4200,
      low_alert: 5000,
      auto_topup: null,
      usage: {
        marketing: { messages: 240, spent: 20400 },
        service: { messages: 1200, spent: 4400 },
      },
    },
    {
      id: 'w2',
      company_id: 'c2',
      name: 'Julocode',
      balance: 31000,
      low_alert: 5000,
      auto_topup: 20000,
      usage: {},
    },
  ],
};

describe('WhatsApp credit', () => {
  it('shows each company’s balance and this month, the cost before sending, and tops up with VAT shown', async () => {
    let topup: Record<string, unknown> = {};
    const assign = vi.fn();
    vi.stubGlobal('location', { ...window.location, assign });
    mockApi({
      'GET /credits': () => json({ data: overview }),
      'POST /credits/estimate': async (r) => {
        const b = (await r.json()) as { count: number };
        return json({
          data: {
            messages: b.count,
            free: 0,
            cost: b.count * 85,
            balance: 4200,
            enough: b.count * 85 <= 4200,
            sentence: `This costs about R${(b.count * 0.85).toFixed(0)} for ${b.count} people. You have R42.`,
          },
        });
      },
      'POST /credits/topup': async (r) => {
        topup = (await r.json()) as Record<string, unknown>;
        return json({ data: { url: 'https://checkout.paystack.com/topup' } });
      },
    });
    renderRoutes([at('/settings/credits', <CreditsPage />)], '/settings/credits');

    const ekasi = await screen.findByRole('region', { name: 'Ekasi iT Solutions' });
    expect(ekasi).toHaveTextContent('R 42.00');
    expect(ekasi).toHaveTextContent('This month: 1 440 messages, R 248.00 · running low');
    expect(screen.getByRole('region', { name: 'Julocode' })).toHaveTextContent(
      'tops up R 200.00 by itself',
    );
    expect(
      await screen.findByText('This costs about R204 for 240 people. You have R42. Top up first.'),
    ).toBeInTheDocument();
    expect(screen.getByText('Number 1234567890: 312 of 1 000 used')).toBeInTheDocument();

    expect(screen.getByText(/R 500.00/, { selector: 'strong' })).toBeInTheDocument();
    expect(screen.getByText(/invoice R 575.00 with VAT/)).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Top up R 500.00' }));
    await waitFor(() => expect(assign).toHaveBeenCalledWith('https://checkout.paystack.com/topup'));
    expect(topup).toEqual({ split: { c1: 50000 } }); // the lowest company, preselected
    expect(screen.queryByRole('region', { name: 'Group inbox' })).not.toBeInTheDocument(); // unused
  });

  it('says plainly when Meta bills the customer’s own card', async () => {
    mockApi({
      'GET /credits': () =>
        json({
          data: { ...overview, enabled: false, can_manage: false, wallets: [overview.wallets[1]] },
        }),
      'POST /credits/estimate': () =>
        json({
          data: {
            messages: 240,
            free: 0,
            cost: 20400,
            balance: 0,
            enough: true,
            sentence: 'This costs about R204 for 240 people. Meta bills your own card for it.',
          },
        }),
    });
    renderRoutes([at('/settings/credits', <CreditsPage />)], '/settings/credits');
    expect(await screen.findByText(/billed by Meta to your own card/)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Top up/ })).not.toBeInTheDocument();
  });
});
