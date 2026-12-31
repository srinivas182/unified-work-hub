import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { PlanPage } from './PlanPage';

afterEach(() => vi.unstubAllGlobals());

const me = {
  user: { id: 'u1', name: 'Muzi', email: 'muzi@example.co.za' },
  workspace: { name: 'Gatsheni Holdings', host: 'g', companies: [] },
  memberships: [],
  permissions: {
    owner: true,
    group: ['organisation.group.manage'],
    companies: {},
    guest_company_ids: [],
  },
};
const offers = [
  { key: 'free', name: 'Free', description: null, price_per_seat: 0, min_seats: 1, modules: [] },
  {
    key: 'starter',
    name: 'Starter',
    description: 'Jobs, inbox and desk',
    price_per_seat: 19900,
    min_seats: 1,
    modules: ['desk'],
  },
  {
    key: 'growth',
    name: 'Growth',
    description: 'Everything',
    price_per_seat: 29900,
    min_seats: 1,
    modules: ['desk', 'property'],
  },
];
const base = {
  status: 'trial',
  paying: false,
  package: { key: 'growth', name: 'Growth' },
  seats: 1,
  trial_ends_on: '2027-02-20',
  monthly: null,
  next_charge: null,
  pending: null,
  cancel_at_period_end: false,
  ends_on: null,
  method: null,
  details: null,
  owing: null,
  invoices: [],
  offers,
  methods: ['card', 'debit_order'],
  vat_registered: true,
  test_mode: true,
};

describe('your package', () => {
  it('shows rewards earned and used, and the next charge after them (Sprint 30D)', async () => {
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /subscription': () =>
        json({
          data: {
            ...base,
            status: 'active',
            paying: true,
            package: { key: 'starter', name: 'Starter' },
            seats: 5,
            monthly: { subtotal: 99500, vat: 14925, total: 114425 },
            next_charge: {
              on: '2027-03-10',
              rewards_off: 15000,
              subtotal: 84500,
              vat: 12675,
              total: 97175,
            },
            method: { kind: 'card', label: 'Visa •••• 4081' },
            rewards: {
              balance: 15000,
              idea: 10000,
              bug: 5000,
              lines: [
                {
                  kind: 'bug',
                  amount: 5000,
                  note: 'Bug: Board slow on phones',
                  date: '2027-02-12',
                },
                {
                  kind: 'idea',
                  amount: 10000,
                  note: 'Idea: Voice notes on jobs',
                  date: '2027-02-11',
                },
              ],
            },
          },
        }),
    });
    renderRoutes([at('/settings/plan', <PlanPage />)], '/settings/plan');
    const card = await screen.findByRole('region', { name: 'Rewards' });
    expect(card).toHaveTextContent('R 150.00 in rewards');
    expect(card).toHaveTextContent('Idea accepted · Idea: Voice notes on jobs');
    expect(card).toHaveTextContent('+R 100.00');
    expect(screen.getByText(/after R 150.00 in rewards/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Suggest an idea' })).toHaveAttribute(
      'href',
      '/ideas?new=idea',
    );
  });

  it('shows the price for today and each month, then sends the owner to pay', async () => {
    let checkout: Record<string, unknown> = {};
    const assign = vi.fn();
    vi.stubGlobal('location', { ...window.location, assign });
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /subscription': () => json({ data: base }),
      'POST /subscription/quote': async (r) => {
        const b = (await r.json()) as { package: string; seats: number };
        const sub = (b.package === 'starter' ? 19900 : 29900) * b.seats;
        const vat = Math.round(sub * 0.15);
        return json({
          data: {
            package: { key: b.package, name: b.package },
            seats: b.seats,
            monthly: { subtotal: sub, vat, total: sub + vat },
            today: { subtotal: sub, vat, total: sub + vat },
            when: 'now',
            explain: 'Then the same on the 10th of each month.',
            next_charge_on: '2027-03-10',
          },
        });
      },
      'POST /subscription/checkout': async (r) => {
        checkout = (await r.json()) as Record<string, unknown>;
        return json({ data: { url: 'https://checkout.paystack.com/abc' } });
      },
    });
    renderRoutes([at('/settings/plan', <PlanPage />)], '/settings/plan');

    expect(
      await screen.findByText('Free trial of Growth until 20 Feb. No card on file.'),
    ).toBeInTheDocument();
    expect(screen.queryByRole('radio', { name: /Free/ })).not.toBeInTheDocument();
    await userEvent.click(screen.getByRole('radio', { name: /Starter/ }));
    for (let i = 0; i < 4; i++)
      await userEvent.click(screen.getByRole('button', { name: 'More people' }));
    expect(await screen.findByText('R 1 144.25 today')).toBeInTheDocument();
    expect(screen.getByText('R 995.00 + VAT R 149.25')).toBeInTheDocument();
    expect(screen.getByText(/Test payments: no money moves/)).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Pay R 1 144.25' }));
    await waitFor(() => expect(assign).toHaveBeenCalledWith('https://checkout.paystack.com/abc'));
    expect(checkout).toMatchObject({
      package: 'starter',
      seats: 5,
      method: 'card',
      email: 'muzi@example.co.za',
      billing_name: 'Gatsheni Holdings',
      vat_number: null,
    });
  });

  it('says what went wrong with a payment and fixes it in one tap', async () => {
    const assign = vi.fn();
    vi.stubGlobal('location', { ...window.location, assign });
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /subscription': () =>
        json({
          data: {
            ...base,
            status: 'past_due',
            paying: true,
            package: { key: 'starter', name: 'Starter' },
            seats: 5,
            monthly: { subtotal: 99500, vat: 14925, total: 114425 },
            method: { kind: 'card', label: 'Visa •••• 4081, expires 11/28' },
            owing: {
              invoice: 'i1',
              number: 'UWH-2027-000002',
              total: 114425,
              since: '2027-03-10',
              attempts: 1,
              next_attempt_on: '2027-03-11',
              failure: 'Insufficient funds',
            },
            invoices: [
              {
                id: 'i0',
                number: 'UWH-2027-000001',
                date: '2027-02-10',
                period: '2027-02-10 – 2027-03-09',
                total: 114425,
                status: 'paid',
              },
            ],
          },
        }),
      'POST /subscription/payment-method': () =>
        json({ data: { url: 'https://checkout.paystack.com/fix' } }),
    });
    renderRoutes([at('/settings/plan', <PlanPage />)], '/settings/plan');
    expect(
      await screen.findByText(/Invoice UWH-2027-000002 for R 1 144.25 didn’t go through/),
    ).toBeInTheDocument();
    expect(screen.getByText(/We’ll try again on 11 Mar/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Download UWH-2027-000001' })).toHaveAttribute(
      'href',
      '/api/v1/subscription/invoices/i0/pdf',
    );
    await userEvent.click(screen.getByRole('button', { name: 'Pay with another card' }));
    await waitFor(() => expect(assign).toHaveBeenCalledWith('https://checkout.paystack.com/fix'));
  });

  it('confirms the payment when the owner comes back from the payment page', async () => {
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /subscription': () => json({ data: base }),
      'POST /subscription/confirm': () =>
        json({ data: { status: 'paid', message: 'Paid. Thank you: your invoice is on its way.' } }),
    });
    renderRoutes([at('/settings/plan', <PlanPage />)], '/settings/plan?reference=inv-1&test=1');
    expect(
      await screen.findByText('Paid. Thank you: your invoice is on its way.'),
    ).toBeInTheDocument();
    expect(seen.filter((r) => r.url.endsWith('/subscription/confirm'))).toHaveLength(1);
  });

  it('adds an add-on, shows what’s already in the package, and removes one (57H)', async () => {
    let active = false;
    const addons = () => [
      {
        key: 'desk-extra',
        name: 'Desk',
        description: null,
        pricing: 'per_person',
        price: 1000,
        module: 'desk',
        included: true,
        active: false,
        quantity: 1,
        ends_on: null,
        monthly: 1000,
        on_sale: true,
      },
      {
        key: 'payroll',
        name: 'Payroll',
        description: 'Payslips and PAYE',
        pricing: 'per_person',
        price: 3900,
        module: 'payroll',
        included: false,
        active,
        quantity: 1,
        ends_on: null,
        monthly: 3900,
        on_sale: true,
      },
    ];
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /subscription': () => json({ data: { ...base, addons: addons() } }),
      'POST /subscription/addons': () => {
        active = true;
        return json({
          data: {
            done: true,
            message: 'Payroll is on. It’s paid with your package from your first payment.',
          },
        });
      },
      'POST /subscription/addons/remove': () => {
        active = false;
        return json({ data: { done: true, message: 'Payroll is off.' } });
      },
    });
    renderRoutes([at('/settings/plan', <PlanPage />)], '/settings/plan');
    expect(await screen.findByText('In your package')).toBeInTheDocument();
    expect(screen.getByText(/R\s?39(,|\.)00 a person a month \+ VAT/)).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Add Payroll' }));
    expect(await screen.findByText(/Payroll is on/)).toBeInTheDocument();
    const add = seen.find((r) => r.url.endsWith('/subscription/addons'));
    expect(await add?.clone().json()).toEqual({ key: 'payroll' });
    await userEvent.click(await screen.findByRole('button', { name: 'Remove Payroll' }));
    expect(await screen.findByText('Payroll is off.')).toBeInTheDocument();
  });
});
