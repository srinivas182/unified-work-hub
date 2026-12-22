import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { sendJson } from '../../lib/quotes';
import { PublicQuotePage } from './PublicQuotePage';
import { QuoteEditor } from './QuoteEditor';

afterEach(() => vi.unstubAllGlobals());

const me = {
  user: { id: 'u1', name: 'Sipho' },
  workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }] },
  memberships: [],
  permissions: {
    owner: false,
    group: [],
    companies: { c1: ['billing.quote.view', 'billing.quote.manage'] },
    guest_company_ids: [],
  },
};

const company = (limit: number | null = null) => ({
  company_id: 'c1',
  company_name: 'Ekasi iT Solutions',
  logo_url: null,
  color: '#0E9F8E',
  legal_name: null,
  registration_number: null,
  vat_registered: true,
  vat_number: '4123456789',
  vat_rate_bp: 1500,
  address: '12 Vilakazi Street',
  email: null,
  phone: null,
  quote_prefix: 'Q-',
  quote_valid_days: 30,
  quote_terms: null,
  prices_include_vat: false,
  quote_approval_from_minor: limit,
  can_change: false,
});

const line = (id: string, description: string, price: number, optional = false) => ({
  id,
  kind: 'item',
  description,
  item_id: null,
  quantity_milli: 1000,
  unit: null,
  unit_price_minor: price,
  discount_bp: 0,
  vat_code: 'standard',
  vat_rate_bp: 1500,
  net_minor: price,
  vat_minor: Math.round(price * 0.15),
  total_minor: Math.round(price * 1.15),
  optional,
  selected: !optional,
});

const quote = (over: Record<string, unknown> = {}, limit: number | null = null) => ({
  id: 'q1',
  company_id: 'c1',
  number: 'Q-0001',
  status: 'draft',
  client_id: null,
  client_name: null,
  deal_id: null,
  bill_to: {
    name: 'Orlando Clinic',
    email: 'thandi@orlandoclinic.co.za',
    phone: null,
    address: null,
    vat_number: null,
  },
  title: 'Wi-Fi',
  issued_on: '2026-12-23',
  valid_until: '2027-01-22',
  prices_include_vat: false,
  vat_registered: true,
  currency: 'ZAR',
  notes: null,
  terms: null,
  lines: [line('l1', 'Access points', 4500000)],
  totals: { subtotal_minor: 4500000, vat_minor: 675000, total_minor: 5175000, by_code: [] },
  lock_version: 3,
  updated_at: null,
  expired: false,
  needs_approval: false,
  sent_at: null,
  sent_via: null,
  viewed_at: null,
  answered_at: null,
  answered_by: null,
  answered_via: null,
  decline_reason: null,
  signed: false,
  events: [],
  company: company(limit),
  can_manage: true,
  ...over,
});

describe('sending a quote', () => {
  it('emails it to the client from the Send button', async () => {
    let body: Record<string, unknown> | undefined;
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /billing/quotes/q1': () => json({ data: quote() }),
      'POST /billing/quotes/q1/send': async (r) => {
        body = (await r.json()) as Record<string, unknown>;
        return json({
          data: {
            url: 'https://ekasi.example/q/abc',
            quote: quote({
              status: 'sent',
              sent_at: '2026-12-23T08:00:00Z',
              events: [
                {
                  kind: 'sent',
                  at: '2026-12-23T08:00:00Z',
                  detail: { channel: 'email', to: 'thandi@orlandoclinic.co.za' },
                  by: 'Sipho',
                },
              ],
            }),
          },
        });
      },
    });
    const user = userEvent.setup();
    renderRoutes([at('/quotes/:quoteId', <QuoteEditor />)], '/quotes/q1');
    await user.click(await screen.findByRole('button', { name: 'Send' }));
    const dialog = screen.getByRole('dialog', { name: 'Send quote Q-0001' });
    expect(
      (within(dialog).getByRole('textbox', { name: 'Their email' }) as HTMLInputElement).value,
    ).toBe('thandi@orlandoclinic.co.za');
    await user.click(within(dialog).getByRole('button', { name: 'Send' }));
    expect(
      await within(dialog).findByText(/Sent to thandi@orlandoclinic.co.za, with the PDF attached/),
    ).toBeTruthy();
    expect(body).toMatchObject({ channel: 'email', to: 'thandi@orlandoclinic.co.za' });
    await user.click(within(dialog).getByRole('button', { name: 'Done' }));
    expect(screen.getByText('Sent')).toBeTruthy();
    expect(screen.getByText('Sipho sent it by email to thandi@orlandoclinic.co.za')).toBeTruthy();
    expect(
      (screen.getByRole('textbox', { name: 'Description' }) as HTMLTextAreaElement).disabled,
    ).toBe(true);
  });

  it('asks for approval when the quote reaches the company’s limit', async () => {
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /billing/quotes/q1': () => json({ data: quote({}, 1000000) }),
      'POST /billing/quotes/q1/submit': () =>
        json({ data: quote({ status: 'awaiting_approval' }, 1000000) }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/quotes/:quoteId', <QuoteEditor />)], '/quotes/q1');
    await user.click(await screen.findByRole('button', { name: 'Send for approval' }));
    expect(await screen.findByText('Waiting for approval')).toBeTruthy();
    expect(screen.getByText(/You’ll hear as soon as it’s approved or sent back/)).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Send' })).toBeNull();
  });

  it('sends the CSRF token with every change', async () => {
    const seen = mockApi({ 'PUT /billing/quotes/q1': () => json({ data: {} }) });
    await sendJson('PUT', 'billing/quotes/q1', { title: 'x' });
    expect(seen[0]!.headers.get('X-XSRF-TOKEN')).toBe('test-token');
  });
});

describe('the client’s quote page', () => {
  const page = (status = 'sent') => ({
    number: 'Q-0001',
    status,
    expired: false,
    title: 'Wi-Fi',
    issued_on: '2026-12-23',
    valid_until: '2027-01-22',
    company: {
      name: 'Ekasi iT Solutions (Pty) Ltd',
      logo_url: null,
      color: '#0E9F8E',
      address: null,
      vat_number: '4123456789',
      registration_number: null,
      email: null,
      phone: null,
    },
    bill_to: { name: 'Orlando Clinic', email: null, phone: null, address: null, vat_number: null },
    vat_registered: true,
    vat_rate_bp: 1500,
    prices_include_vat: false,
    lines: [line('l1', 'Access points', 100000), line('l2', 'Yearly support', 50000, true)],
    totals: { subtotal_minor: 100000, vat_minor: 15000, total_minor: 115000 },
    notes: null,
    terms: '50% deposit',
    answered:
      status === 'accepted'
        ? { at: '2026-12-23T09:00:00Z', by: 'Thandi Nkosi', via: 'online', reason: null }
        : null,
    notice: 'By accepting, you agree to this quote and its terms.',
  });

  it('lets the client add an extra and accept with their name', async () => {
    let body: Record<string, unknown> | undefined;
    mockApi({
      'GET /quote-links/tok': () => json({ data: page() }),
      'POST /quote-links/tok/accept': async (r) => {
        body = (await r.json()) as Record<string, unknown>;
        return json({ data: page('accepted') });
      },
    });
    const user = userEvent.setup();
    renderRoutes([at('/q/:token', <PublicQuotePage />)], '/q/tok');
    expect(
      await screen.findByRole('heading', { name: 'Accept the quote for R 1 150.00' }),
    ).toBeTruthy();
    await user.click(screen.getByRole('checkbox', { name: 'Add Yearly support' }));
    expect(screen.getByRole('heading', { name: 'Accept the quote for R 1 725.00' })).toBeTruthy();
    const name = screen.getByRole('textbox', { name: 'Your full name' });
    await user.clear(name);
    await user.type(name, 'Thandi Nkosi');
    await user.click(screen.getByRole('checkbox', { name: /By accepting/ }));
    await user.click(screen.getByRole('button', { name: 'Accept' }));
    await waitFor(() => expect(screen.getByText(/Accepted by Thandi Nkosi/)).toBeTruthy());
    expect(body).toMatchObject({ name: 'Thandi Nkosi', agree: true, chosen: ['l2'] });
    expect(screen.queryByRole('button', { name: 'Accept' })).toBeNull();
  });

  it('explains a link that doesn’t work', async () => {
    mockApi({ 'GET /quote-links/bad': () => json({ status: 404, title: 'Link not found' }, 404) });
    renderRoutes([at('/q/:token', <PublicQuotePage />)], '/q/bad');
    expect(await screen.findByText('This link doesn’t work')).toBeTruthy();
  });
});
