import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../test/render';
import { PartnerHome, PartnerSignInPage } from './PartnersApp';
import type { PartnerOverview } from './client';

afterEach(() => vi.unstubAllGlobals());

const overview = (invited = false): PartnerOverview => ({
  partner: {
    name: 'Ekasi iT Solutions',
    code: 'EKASI',
    commission_percent: 20,
    commission_months: 12,
  },
  me: { name: 'Sipho', email: 'sipho@ekasi.example' },
  link: 'https://app.uwh.example/sign-up?ref=EKASI',
  balance: 19900,
  earned: 59700,
  paid_out: 39800,
  customers: [
    {
      id: 'r1',
      name: 'Soweto Pharmacy',
      email: null,
      stage: 'paying',
      status: 'active',
      seats: 5,
      invited_at: null,
      signed_up_at: '2027-01-02',
      first_paid_at: '2027-01-16',
      earning_until: '2028-01-16',
      earning: true,
      earned: 59700,
    },
    ...(invited
      ? [
          {
            id: 'r2',
            name: 'Mzansi Plumbing',
            email: 'owner@mzansi.example',
            stage: 'invited' as const,
            status: null,
            seats: null,
            invited_at: '2027-03-02',
            signed_up_at: null,
            first_paid_at: null,
            earning_until: null,
            earning: true,
            earned: 0,
          },
        ]
      : []),
  ],
  ledger: [
    {
      id: 'l1',
      kind: 'commission',
      amount: 19900,
      note: '20% of invoice UWH-0042',
      customer: 'Soweto Pharmacy',
      at: '2027-03-01T08:00:00Z',
    },
  ],
});

describe('partner portal', () => {
  it('sends a sign-in link without saying whether the address is a partner', async () => {
    let asked: unknown = null;
    mockApi({
      'POST /partners/sign-in/link': async (r) => {
        asked = await r.json();
        return json({ status: 'check_email' }, 202);
      },
    });
    renderRoutes([at('/sign-in', <PartnerSignInPage />)], '/sign-in');
    await userEvent.type(screen.getByLabelText(/Your work email/), 'sipho@ekasi.example');
    await userEvent.click(screen.getByRole('button', { name: /Email me a sign-in link/ }));
    expect(await screen.findByText(/If/)).toHaveTextContent(
      'If sipho@ekasi.example is a partner address',
    );
    expect(asked).toEqual({ email: 'sipho@ekasi.example' });
  });

  it('shows the link, what they earned, and invites a customer', async () => {
    let invited: unknown = null;
    mockApi({
      'GET /partners/me': () => json({ data: overview() }),
      'POST /partners/invitations': async (r) => {
        invited = await r.json();
        return json({ data: overview(true) }, 201);
      },
    });
    renderRoutes([at('/', <PartnerHome />)], '/');
    expect(await screen.findByText('https://app.uwh.example/sign-up?ref=EKASI')).toBeTruthy();
    expect(screen.getByText('Owed to you').nextSibling).toHaveTextContent('R 199.00');
    expect(screen.getByText('Soweto Pharmacy', { selector: 'p' })).toBeTruthy();
    await userEvent.type(screen.getByLabelText('Business name'), 'Mzansi Plumbing');
    await userEvent.type(screen.getByLabelText('Owner’s email'), 'owner@mzansi.example');
    await userEvent.click(screen.getByRole('button', { name: /Send invitation/ }));
    await waitFor(() =>
      expect(invited).toEqual({
        customer_name: 'Mzansi Plumbing',
        email: 'owner@mzansi.example',
        note: null,
      }),
    );
    expect(await screen.findByText('Invited')).toBeTruthy();
    expect(screen.getByText(/Sent to owner@mzansi.example/)).toBeTruthy();
  });
});
