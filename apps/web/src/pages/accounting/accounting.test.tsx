import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import type { Account, BooksView } from '../../lib/accounting';
import { AccountingPage } from './AccountingPage';

afterEach(() => vi.unstubAllGlobals());

const me = {
  user: { id: 'u1', name: 'Zanele' },
  workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }] },
  memberships: [],
  permissions: {
    owner: false,
    group: [],
    companies: { c1: ['accounting.books.view', 'accounting.books.manage'] },
    guest_company_ids: [],
  },
};
const industries = [
  { key: 'services', name: 'Services', blurb: 'Most service businesses.' },
  { key: 'construction', name: 'Construction and trades', blurb: 'Contract income, retentions.' },
];
const months = (from: number, closedUpTo: number) =>
  Array.from({ length: 12 }, (_, i) => {
    const d = new Date(Date.UTC(from, 2 + i, 1));
    const iso = d.toISOString().slice(0, 10);
    const end = new Date(Date.UTC(from, 3 + i, 0)).toISOString().slice(0, 10);
    return {
      label: d.toLocaleString('en-ZA', { month: 'short', year: 'numeric' }),
      from: iso,
      to: end,
      closed: i < closedUpTo,
    };
  });
const books: BooksView = {
  books: {
    company_id: 'c1',
    industry: 'services',
    industry_name: 'Services',
    year_end_month: 2,
    currency: 'ZAR',
    starts_on: '2025-03-01',
    lock_date: '2025-04-30',
  },
  industries,
  years: [
    {
      label: 'Year ending 28 Feb 2025',
      from: '2024-03-01',
      to: '2025-02-28',
      months: months(2024, 12),
    },
    {
      label: 'Year ending 28 Feb 2026',
      from: '2025-03-01',
      to: '2026-02-28',
      months: months(2025, 2),
    },
  ],
  can_manage: true,
  can_reopen: false,
};
const account = (p: Partial<Account>): Account => ({
  id: 'a1',
  code: '1000',
  name: 'Bank',
  type: 'asset',
  subtype: 'bank',
  system: false,
  system_key: null,
  description: null,
  intercompany: false,
  archived: false,
  ...p,
});

describe('Accounting', () => {
  it('sets up the books in one step from the industry and year end', async () => {
    let set = false;
    const calls = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /accounting/books': () =>
        json({
          data: set
            ? books
            : { books: null, industries, years: [], can_manage: true, can_reopen: false },
        }),
      'GET /accounting/accounts': () => json({ data: [] }),
      'POST /accounting/books': () => {
        set = true;
        return json({ data: books.books }, 201);
      },
    });
    renderRoutes([at('/accounting', <AccountingPage />)], '/accounting');
    await userEvent.click(await screen.findByText('Construction and trades'));
    expect(screen.getByRole('combobox', { name: /financial year end/ })).toHaveValue('2');
    await userEvent.click(screen.getByRole('button', { name: 'Set up the books' }));
    expect(await screen.findByRole('tab', { name: 'Chart of accounts' })).toBeInTheDocument();
    const post = calls.find((r) => r.method === 'POST');
    expect(await post?.clone().json()).toMatchObject({
      company_id: 'c1',
      industry: 'construction',
      year_end_month: 2,
    });
  });

  it('groups accounts the way owners think and locks the ones the platform keeps', async () => {
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /accounting/books': () => json({ data: books }),
      'GET /accounting/accounts': () =>
        json({
          data: [
            account({ system: true, system_key: 'bank' }),
            account({
              id: 'a2',
              code: '6460',
              name: 'Generator fuel',
              type: 'expense',
              subtype: 'expense',
            }),
          ],
        }),
    });
    renderRoutes([at('/accounting', <AccountingPage />)], '/accounting');
    expect(await screen.findByText('What you own')).toBeInTheDocument();
    const bank = (await screen.findByText('Bank')).closest('li') as HTMLElement;
    expect(within(bank).getByText('Kept by the platform')).toBeInTheDocument();
    expect(within(bank).queryByRole('button', { name: 'Archive Bank' })).toBeNull();
    expect(screen.getByRole('button', { name: 'Archive Generator fuel' })).toBeInTheDocument();
    await userEvent.type(screen.getByRole('textbox', { name: 'Find an account' }), 'gen');
    expect(screen.queryByText('Bank')).toBeNull();
  });

  it('closes the next finished month in one press', async () => {
    const calls = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /accounting/books': () => json({ data: books }),
      'GET /accounting/accounts': () => json({ data: [] }),
      'POST /accounting/books/close': () =>
        json({ data: { books: books.books, years: books.years } }),
    });
    renderRoutes([at('/accounting', <AccountingPage />)], '/accounting');
    await userEvent.click(await screen.findByRole('tab', { name: 'Months' }));
    expect(screen.getByText(/closed up to/)).toHaveTextContent('30 April 2025');
    await userEvent.click(screen.getByRole('button', { name: /Close May 2025/ }));
    await waitFor(() =>
      expect(calls.some((r) => r.url.endsWith('/accounting/books/close'))).toBe(true),
    );
  });
});
