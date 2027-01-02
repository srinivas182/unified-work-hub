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
    expect(await screen.findByRole('tab', { name: 'For your accountant' })).toBeInTheDocument();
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
    await userEvent.click(await screen.findByRole('tab', { name: 'For your accountant' }));
    await userEvent.click(await screen.findByRole('tab', { name: 'Chart of accounts' }));
    expect(await screen.findByText('What you own')).toBeInTheDocument();
    const bank = (await screen.findAllByText('Bank'))
      .map((e) => e.closest('li'))
      .find(Boolean) as HTMLElement;
    expect(within(bank).getByText('Kept by the platform')).toBeInTheDocument();
    expect(within(bank).queryByRole('button', { name: 'Archive Bank' })).toBeNull();
    expect(screen.getByRole('button', { name: 'Archive Generator fuel' })).toBeInTheDocument();
    await userEvent.type(screen.getByRole('textbox', { name: 'Find an account' }), 'gen');
    expect(screen.queryAllByText('Bank').filter((e) => e.closest('li'))).toHaveLength(0);
  });

  it('closes the next finished month in one press', async () => {
    const calls = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /accounting/books': () => json({ data: books }),
      'GET /accounting/accounts': () => json({ data: [] }),
      'GET /accounting/journals': () => json({ data: [], meta: { next: null } }),
      'POST /accounting/books/close': () =>
        json({ data: { books: books.books, years: books.years } }),
    });
    renderRoutes([at('/accounting', <AccountingPage />)], '/accounting');
    await userEvent.click(await screen.findByRole('tab', { name: 'For your accountant' }));
    await userEvent.click(await screen.findByRole('tab', { name: 'Close a month' }));
    expect(screen.getByText(/closed up to/)).toHaveTextContent('30 April 2025');
    await userEvent.click(screen.getByRole('button', { name: /Close May 2025/ }));
    await waitFor(() =>
      expect(calls.some((r) => r.url.endsWith('/accounting/books/close'))).toBe(true),
    );
  });

  it('checks a journal balances as you type and only then lets you post', async () => {
    const poster = {
      ...me,
      permissions: {
        ...me.permissions,
        companies: { c1: [...me.permissions.companies.c1, 'accounting.journals.post'] },
      },
    };
    const calls = mockApi({
      'GET /me': () => json({ data: poster }),
      'GET /accounting/books': () => json({ data: books }),
      'GET /accounting/journals': () => json({ data: [], meta: { next: null } }),
      'GET /accounting/accounts': () =>
        json({
          data: [
            account({ system: true }),
            account({
              id: 'a2',
              code: '6250',
              name: 'Depreciation',
              type: 'expense',
              subtype: 'expense',
            }),
          ],
        }),
      'POST /accounting/journals': () => json({ data: { id: 'e1' } }, 201),
      'GET /accounting/journals/e1': () =>
        json({
          data: {
            id: 'e1',
            number: 'J-000001',
            date: '2025-05-31',
            kind: 'manual',
            memo: 'Depreciation',
            total_minor: 50000,
            source_type: null,
            source_id: null,
            reversed: false,
            reverses_id: null,
            by_platform: false,
            posted_by: 'Zanele',
            created_at: '',
            reverses: null,
            reversed_by: null,
            lines: [],
          },
        }),
    });
    renderRoutes([at('/accounting', <AccountingPage />)], '/accounting');
    await userEvent.click(await screen.findByRole('tab', { name: 'For your accountant' }));
    await userEvent.click(await screen.findByRole('tab', { name: 'Journals' }));
    await userEvent.click(await screen.findByRole('button', { name: 'New journal' }));
    await userEvent.type(
      screen.getByRole('textbox', { name: 'What it’s for' }),
      'Depreciation for May',
    );
    await userEvent.selectOptions(
      screen.getByRole('combobox', { name: 'Account on line 1' }),
      'a2',
    );
    await userEvent.selectOptions(
      screen.getByRole('combobox', { name: 'Account on line 2' }),
      'a1',
    );
    await userEvent.type(screen.getByRole('textbox', { name: 'Debit on line 1' }), '500');
    await userEvent.type(screen.getByRole('textbox', { name: 'Credit on line 2' }), '450');
    expect(screen.getByRole('status')).toHaveTextContent('Out by R 50.00: debits are more');
    expect(screen.getByRole('button', { name: 'Save to the books' })).toBeDisabled();
    await userEvent.clear(screen.getByRole('textbox', { name: 'Credit on line 2' }));
    await userEvent.type(screen.getByRole('textbox', { name: 'Credit on line 2' }), '500');
    expect(screen.getByRole('status')).toHaveTextContent('Balanced');
    await userEvent.click(screen.getByRole('button', { name: 'Save to the books' }));
    const post = calls.find((r) => r.method === 'POST');
    await waitFor(() => expect(post).toBeDefined());
    expect(await post?.clone().json()).toMatchObject({
      lines: [
        { account_id: 'a2', debit_minor: 50000 },
        { account_id: 'a1', credit_minor: 50000 },
      ],
    });
    expect(await screen.findByRole('complementary', { name: 'Journal' })).toBeInTheDocument();
  });

  it('shows the trial balance balancing, by type', async () => {
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /accounting/books': () => json({ data: books }),
      'GET /accounting/journals': () => json({ data: [], meta: { next: null } }),
      'GET /accounting/trial-balance': () =>
        json({
          data: {
            as_at: '2025-05-31',
            year_from: '2025-03-01',
            rows: [
              {
                account_id: 'a1',
                code: '1000',
                name: 'Bank',
                type: 'asset',
                debit_minor: 120000,
                credit_minor: 0,
              },
              {
                account_id: 'a3',
                code: '4000',
                name: 'Sales',
                type: 'income',
                debit_minor: 0,
                credit_minor: 120000,
              },
            ],
            debit_minor: 120000,
            credit_minor: 120000,
            balanced: true,
          },
        }),
    });
    renderRoutes([at('/accounting', <AccountingPage />)], '/accounting');
    await userEvent.click(await screen.findByRole('tab', { name: 'For your accountant' }));
    await userEvent.click(await screen.findByRole('tab', { name: 'Trial balance' }));
    expect(await screen.findByText(/Balances: R 1 200.00 each side/)).toBeInTheDocument();
    expect(screen.getByText('What you own')).toBeInTheDocument();
    expect(screen.getByText('Income')).toBeInTheDocument();
  });

  it('shows what couldn’t post with the reason, and tries again in one press', async () => {
    let fixed = false;
    const calls = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /accounting/books': () => json({ data: books }),
      'GET /accounting/journals': () => json({ data: [], meta: { next: null } }),
      'GET /accounting/posting-issues': () =>
        json({
          data: fixed
            ? []
            : [
                {
                  id: 'i1',
                  source_type: 'invoice',
                  source_id: 'inv1',
                  label: 'Invoice EKA-INV0001',
                  problem: 'The books need their “vat_output” account.',
                  tries: 1,
                  since: '',
                },
              ],
        }),
      'POST /accounting/catch-up': () => {
        fixed = true;
        return json({ data: { posted: 1, issues: 0 } });
      },
    });
    renderRoutes([at('/accounting', <AccountingPage />)], '/accounting');
    expect(await screen.findByText('1 thing couldn’t post to the books')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Invoice EKA-INV0001' })).toHaveAttribute(
      'href',
      '/invoices/inv1',
    );
    // The first Try again is the posting note's (the overview below isn't answered in this test).
    await userEvent.click(screen.getAllByRole('button', { name: 'Try again' })[0]!);
    await waitFor(() =>
      expect(screen.queryByText('1 thing couldn’t post to the books')).toBeNull(),
    );
    expect(calls.some((r) => r.url.endsWith('/accounting/catch-up'))).toBe(true);
  });

  it('chooses once where a supplier’s invoices land, from accounts that fit', async () => {
    const calls = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /accounting/books': () => json({ data: books }),
      'GET /accounting/journals': () => json({ data: [], meta: { next: null } }),
      'GET /accounting/accounts': () =>
        json({
          data: [
            account({ system: true, system_key: 'bank' }),
            account({ id: 'a2', code: '1520', name: 'Computer equipment', subtype: 'fixed_asset' }),
            account({ id: 'a3', code: '4000', name: 'Sales', type: 'income', subtype: 'sales' }),
          ],
        }),
      'GET /accounting/mappings': () =>
        json({
          data: {
            items: [],
            suppliers: [{ ref: 's1', name: 'Rectron', account_id: null }],
            methods: [{ ref: 'eft', name: 'EFT', account_id: null }],
            defaults: {
              item: '4000 Sales',
              supplier: '5000 Cost of sales',
              payment_method: '1000 Bank',
            },
          },
        }),
      'PUT /accounting/mappings': () =>
        json({
          data: {
            items: [],
            suppliers: [{ ref: 's1', name: 'Rectron', account_id: 'a2' }],
            methods: [{ ref: 'eft', name: 'EFT', account_id: null }],
            defaults: {
              item: '4000 Sales',
              supplier: '5000 Cost of sales',
              payment_method: '1000 Bank',
            },
          },
        }),
    });
    renderRoutes([at('/accounting', <AccountingPage />)], '/accounting');
    await userEvent.click(await screen.findByRole('tab', { name: 'For your accountant' }));
    await userEvent.click(await screen.findByRole('tab', { name: 'Where it lands' }));
    const rectron = await screen.findByRole('combobox', { name: 'Where Rectron lands' });
    expect(
      within(rectron).getByRole('option', { name: 'Default: 5000 Cost of sales' }),
    ).toBeInTheDocument();
    expect(within(rectron).queryByRole('option', { name: '4000 Sales' })).toBeNull();
    await userEvent.selectOptions(rectron, 'a2');
    const put = calls.find((r) => r.method === 'PUT');
    await waitFor(() => expect(put).toBeDefined());
    expect(await put?.clone().json()).toMatchObject({
      kind: 'supplier',
      ref: 's1',
      account_id: 'a2',
    });
  });

  it('shows the group side by side and says when loans between companies don’t agree', async () => {
    const two = {
      ...me,
      workspace: {
        ...me.workspace,
        companies: [
          { id: 'c1', name: 'Ekasi iT Solutions' },
          { id: 'c2', name: 'Julocode' },
        ],
      },
      permissions: {
        ...me.permissions,
        companies: { c1: ['accounting.books.view'], c2: ['accounting.books.view'] },
      },
    };
    mockApi({
      'GET /me': () => json({ data: two }),
      'GET /accounting/books': () => json({ data: books }),
      'GET /accounting/journals': () => json({ data: [], meta: { next: null } }),
      'GET /accounting/group': () =>
        json({
          data: {
            as_at: '2026-12-24',
            companies: [
              {
                company_id: 'c1',
                name: 'Ekasi iT Solutions',
                books: true,
                assets_minor: 5_000_000,
                liabilities_minor: 0,
                equity_minor: 5_000_000,
                income_minor: 0,
                costs_minor: 0,
                profit_minor: 0,
                owed_by_group_minor: 5_000_000,
                owes_group_minor: 0,
                lock_date: null,
              },
              { company_id: 'c2', name: 'Julocode', books: false },
            ],
            between: { owed_to: 5_000_000, owed_by: 4_000_000, difference: 1_000_000 },
          },
        }),
    });
    renderRoutes([at('/accounting', <AccountingPage />)], '/accounting');
    await userEvent.click(await screen.findByRole('tab', { name: 'Group' }));
    await userEvent.click(await screen.findByRole('tab', { name: 'Side by side' }));
    expect(await screen.findByText(/Loans between companies don’t agree/)).toHaveTextContent(
      'R 10 000.00 apart',
    );
    expect(screen.getByText('Owed R 50 000.00 by group companies')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Set them up' })).toBeInTheDocument();
  });

  it('shows the group profit and loss with amounts between companies taken out', async () => {
    const two = {
      ...me,
      workspace: {
        ...me.workspace,
        companies: [
          { id: 'c1', name: 'Ekasi iT Solutions' },
          { id: 'c2', name: 'Julocode' },
        ],
      },
      permissions: {
        ...me.permissions,
        companies: { c1: ['accounting.books.view'], c2: ['accounting.books.view'] },
      },
    };
    mockApi({
      'GET /me': () => json({ data: two }),
      'GET /accounting/books': () => json({ data: books }),
      'GET /accounting/journals': () => json({ data: [], meta: { next: null } }),
      'GET /accounting/group/profit-and-loss': () =>
        json({
          data: {
            from: '2026-03-01',
            to: '2026-12-24',
            companies: [
              { company_id: 'c1', name: 'Ekasi iT Solutions' },
              { company_id: 'c2', name: 'Julocode' },
            ],
            missing: [],
            sections: [
              {
                key: 'other_income',
                label: 'Other income',
                rows: [
                  {
                    key: '4500|Fees',
                    code: '4500',
                    name: 'Management fees from group companies',
                    amounts: { c1: 500_000 },
                    eliminated_minor: -500_000,
                    group_minor: 0,
                    between: true,
                  },
                ],
                totals: { c1: 500_000, c2: 0 },
                eliminated_minor: -500_000,
                group_minor: 0,
              },
            ],
            profit: { c1: 10_500_000, c2: 500_000 },
            profit_eliminated_minor: 0,
            group_profit_minor: 11_000_000,
            difference_minor: 0,
          },
        }),
    });
    renderRoutes([at('/accounting', <AccountingPage />)], '/accounting');
    await userEvent.click(await screen.findByRole('tab', { name: 'Group' }));
    expect(await screen.findByText('between group companies')).toBeInTheDocument();
    expect(screen.getByText('R 110 000.00')).toBeInTheDocument();
    expect(screen.getByText(/cancel out/)).toBeInTheDocument();
  });
});
