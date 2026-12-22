import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import {
  money,
  parseQuantity,
  totalsFor,
  workOut,
  blankLine,
  type QuoteLine,
} from '../../lib/quotes';
import { QuoteEditor } from './QuoteEditor';
import { QuotesPage } from './QuotesPage';

afterEach(() => vi.unstubAllGlobals());

const me = {
  user: { id: 'u1', name: 'Sipho' },
  workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }] },
  memberships: [],
  permissions: {
    owner: false,
    group: [],
    companies: { c1: ['billing.quote.view', 'billing.quote.manage', 'billing.settings.manage'] },
    guest_company_ids: [],
  },
};

const company = (vat: boolean | null) => ({
  company_id: 'c1',
  company_name: 'Ekasi iT Solutions',
  logo_url: null,
  color: '#0E9F8E',
  legal_name: 'Ekasi iT Solutions (Pty) Ltd',
  registration_number: null,
  vat_registered: vat,
  vat_number: vat ? '4123456789' : null,
  vat_rate_bp: 1500,
  address: '12 Vilakazi Street',
  email: null,
  phone: null,
  quote_prefix: 'Q-',
  quote_valid_days: 30,
  quote_terms: null,
  prices_include_vat: false,
  quote_approval_from_minor: null as number | null,
  can_change: true,
});

const quote = (vat: boolean | null, lines: unknown[] = []) => ({
  id: 'q1',
  company_id: 'c1',
  number: 'Q-0001',
  status: 'draft',
  client_id: null,
  client_name: null,
  deal_id: null,
  bill_to: {
    name: 'Soweto Primary School',
    email: null,
    phone: null,
    address: null,
    vat_number: null,
  },
  title: 'Campus Wi-Fi',
  issued_on: '2026-12-23',
  valid_until: '2027-01-22',
  prices_include_vat: false,
  vat_registered: vat === true,
  currency: 'ZAR',
  notes: null,
  terms: null,
  lines,
  totals: { subtotal_minor: 0, vat_minor: 0, total_minor: 0, by_code: [] },
  lock_version: 1,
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
  events: [] as unknown[],
  company: company(vat),
  can_manage: true,
});

const line = (p: Partial<QuoteLine>): QuoteLine => ({ ...blankLine(), ...p });

describe('quote sums', () => {
  it('match the server: VAT per line, rounded to the cent', () => {
    expect(workOut(line({ quantity_milli: 24000, unit_price_minor: 189900 }), true, false)).toEqual(
      {
        vat_code: 'standard',
        net_minor: 4557600,
        vat_minor: 683640,
        total_minor: 5241240,
      },
    );
    expect(workOut(line({ unit_price_minor: 9999 }), true, true)).toMatchObject({
      net_minor: 8695,
      vat_minor: 1304,
    });
    expect(
      workOut(line({ unit_price_minor: 50000, vat_code: 'zero' }), true, false).vat_minor,
    ).toBe(0);
    expect(workOut(line({ unit_price_minor: 50000 }), false, false)).toMatchObject({
      vat_code: 'none',
      total_minor: 50000,
    });
    const t = totalsFor(
      [
        line({ unit_price_minor: 100000 }),
        line({ quantity_milli: 3000, unit_price_minor: 33333 }),
        line({ unit_price_minor: 20000, vat_code: 'zero' }),
      ],
      true,
      false,
    );
    expect(t).toMatchObject({ subtotal_minor: 219999, vat_minor: 30000, total_minor: 249999 });
  });

  it('reads quantities and shows rands with cents', () => {
    expect(parseQuantity('1,5')).toBe(1500);
    expect(parseQuantity('24')).toBe(24000);
    expect(parseQuantity('abc')).toBeNull();
    expect(money(5241240)).toBe('R 52 412.40');
  });
});

describe('the quote editor', () => {
  it('totals as you type and saves the draft by itself', async () => {
    let saved: Record<string, unknown> | undefined;
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /billing/quotes/q1': () => json({ data: quote(true) }),
      'PUT /billing/quotes/q1': async (r) => {
        saved = (await r.json()) as Record<string, unknown>;
        return json({ data: { ...quote(true), lock_version: 2 } });
      },
    });
    const user = userEvent.setup();
    renderRoutes([at('/quotes/:quoteId', <QuoteEditor />)], '/quotes/q1');
    const paper = await screen.findByRole('article', { name: 'Quote Q-0001' });
    expect(within(paper).getByText('VAT no. 4123456789')).toBeTruthy();

    await user.type(within(paper).getByRole('textbox', { name: 'Description' }), 'Access point');
    const qty = within(paper).getByRole('textbox', { name: 'Quantity' });
    await user.clear(qty);
    await user.type(qty, '24');
    const price = within(paper).getByRole('textbox', { name: 'Price' });
    await user.clear(price);
    await user.type(price, '1899');

    expect(within(paper).getByText('R 52 412.40')).toBeTruthy(); // total with VAT
    expect(within(paper).getByText('VAT 15%')).toBeTruthy();
    await waitFor(() => expect(screen.getByRole('status').textContent).toContain('Saved'), {
      timeout: 3000,
    });
    expect(saved).toMatchObject({
      lock_version: 1,
      lines: [
        {
          kind: 'item',
          description: 'Access point',
          quantity_milli: 24000,
          unit_price_minor: 189900,
          vat_code: 'standard',
        },
      ],
    });
  });

  it('asks once whether the company is registered for VAT', async () => {
    let body: Record<string, unknown> | undefined;
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /billing/quotes/q1': () => json({ data: quote(null) }),
      'PUT /billing/settings': async (r) => {
        body = (await r.json()) as Record<string, unknown>;
        return json({ data: company(true) });
      },
    });
    const user = userEvent.setup();
    renderRoutes([at('/quotes/:quoteId', <QuoteEditor />)], '/quotes/q1');
    expect(await screen.findByText('Is Ekasi iT Solutions registered for VAT?')).toBeTruthy();
    await user.click(screen.getByRole('button', { name: 'Yes' }));
    await user.type(screen.getByRole('textbox', { name: 'VAT number' }), '4123456789');
    await user.click(screen.getByRole('button', { name: 'Save and add VAT' }));
    await waitFor(() =>
      expect(screen.queryByText('Is Ekasi iT Solutions registered for VAT?')).toBeNull(),
    );
    expect(body).toMatchObject({
      company_id: 'c1',
      vat_registered: true,
      vat_number: '4123456789',
    });
    expect(screen.getByText('VAT no. 4123456789')).toBeTruthy();
  });

  it('adds the lines you tick from “Write the lines for me”', async () => {
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /billing/quotes/q1': () => json({ data: quote(true) }),
      'POST /billing/quotes/write-lines': () =>
        json({
          data: {
            from_ai: true,
            lines: [
              {
                description: 'Access point',
                quantity_milli: 24000,
                unit: null,
                unit_price_minor: 189900,
                vat_code: 'standard',
                item_id: 'i1',
                needs_price: false,
              },
              {
                description: 'Site survey',
                quantity_milli: 1000,
                unit: null,
                unit_price_minor: 0,
                vat_code: 'standard',
                item_id: null,
                needs_price: true,
              },
            ],
          },
        }),
      'PUT /billing/quotes/q1': () => json({ data: { ...quote(true), lock_version: 2 } }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/quotes/:quoteId', <QuoteEditor />)], '/quotes/q1');
    await user.click(await screen.findByRole('button', { name: 'Write the lines for me' }));
    await user.type(
      screen.getByRole('textbox', { name: /Describe the work/ }),
      '24 access points and a site survey',
    );
    await user.click(screen.getByRole('button', { name: 'Suggest lines' }));
    expect(await screen.findByText('Needs a price')).toBeTruthy();
    await user.click(screen.getByRole('button', { name: 'Add 2 lines' }));
    const paper = screen.getByRole('article', { name: 'Quote Q-0001' });
    expect(
      within(paper)
        .getAllByRole('textbox', { name: 'Description' })
        .map((e) => (e as HTMLTextAreaElement).value),
    ).toEqual(['Access point', 'Site survey']);
    expect(within(paper).getByText('R 52 412.40')).toBeTruthy();
  });
});

describe('the quotes list', () => {
  it('lists quotes and starts a new one', async () => {
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /billing/quotes': () =>
        json({
          data: {
            can_manage: true,
            quotes: [
              {
                id: 'q1',
                number: 'Q-0001',
                status: 'draft',
                title: 'Campus Wi-Fi',
                client_id: 'cl1',
                client_name: 'Soweto Primary School',
                bill_to_name: null,
                total_minor: 5241240,
                currency: 'ZAR',
                issued_on: '2026-12-23',
                valid_until: null,
                updated_at: null,
              },
            ],
          },
        }),
      'POST /billing/quotes': () => json({ data: quote(true) }, 201),
      'GET /billing/quotes/q1': () => json({ data: quote(true) }),
    });
    const user = userEvent.setup();
    renderRoutes(
      [at('/quotes', <QuotesPage />), at('/quotes/:quoteId', <QuoteEditor />)],
      '/quotes',
    );
    expect(await screen.findByText('Soweto Primary School')).toBeTruthy();
    expect(screen.getByText('R 52 412.40')).toBeTruthy();
    await user.click(screen.getAllByRole('button', { name: /New quote/ })[0]!);
    expect(await screen.findByRole('article', { name: 'Quote Q-0001' })).toBeTruthy();
    expect(seen.some((r) => r.method === 'POST' && r.url.endsWith('/billing/quotes'))).toBe(true);
  });
});
