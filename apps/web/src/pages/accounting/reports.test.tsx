import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import type { BooksView } from '../../lib/accounting';
import { AccountingPage } from './AccountingPage';

afterEach(() => vi.unstubAllGlobals());

const me = {
  user: { id: 'u1', name: 'Zanele' },
  workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }] },
  memberships: [],
  permissions: {
    owner: false,
    group: [],
    companies: { c1: ['accounting.books.view'] },
    guest_company_ids: [],
  },
};
const books: BooksView = {
  books: {
    company_id: 'c1',
    industry: 'services',
    industry_name: 'Services',
    year_end_month: 2,
    currency: 'ZAR',
    starts_on: '2025-03-01',
    lock_date: null,
  },
  industries: [],
  years: [],
  can_manage: false,
  can_reopen: false,
};
const section = (key: string, label: string, amount: number) => ({
  key,
  label,
  rows: [{ account_id: key, code: '4000', name: label, amount_minor: amount, compare_minor: 0 }],
  total_minor: amount,
  compare_minor: 0,
});

describe('Reports', () => {
  it('shows profit and loss, a balance sheet that balances and a cash flow that agrees', async () => {
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /accounting/books': () => json({ data: books }),
      'GET /accounting/reports/profit-and-loss': () =>
        json({
          data: {
            from: '2026-03-01',
            to: '2026-08-31',
            compare_from: '2025-09-01',
            compare_to: '2026-02-28',
            sections: [
              section('sales', 'Income', 3000000),
              section('cost_of_sales', 'Cost of sales', 1200000),
            ],
            gross_profit_minor: 1800000,
            net_profit_minor: 1800000,
            compare_gross_minor: 0,
            compare_net_minor: 0,
          },
        }),
      'GET /accounting/reports/balance-sheet': () =>
        json({
          data: {
            as_at: '2026-08-31',
            year_from: '2026-03-01',
            sections: [section('current_assets', 'What you own now (current assets)', 9200000)],
            assets_minor: 10700000,
            liabilities_minor: 2700000,
            equity_minor: 8000000,
            balanced: true,
            profit_this_year_minor: 1800000,
          },
        }),
      'GET /accounting/reports/cash-flow': () =>
        json({
          data: {
            from: '2026-03-01',
            to: '2026-08-31',
            lines: [
              { key: 'profit', label: 'Profit for the period', amount_minor: 1800000 },
              { key: 'loans', label: 'Loans received or repaid', amount_minor: 2500000 },
            ],
            operating_minor: 1800000,
            investing_minor: 0,
            financing_minor: 2500000,
            net_change_minor: 4300000,
            cash_start_minor: 0,
            cash_end_minor: 4300000,
            agrees: true,
          },
        }),
    });
    renderRoutes([at('/accounting', <AccountingPage />)], '/accounting');
    await userEvent.click(await screen.findByRole('tab', { name: 'Reports' }));
    expect(await screen.findByText('Gross profit')).toBeInTheDocument();
    expect(screen.getByText('Net profit')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('tab', { name: 'Balance sheet' }));
    expect(await screen.findByText(/It balances/)).toBeInTheDocument();
    await userEvent.click(screen.getByRole('tab', { name: 'Cash flow' }));
    expect(
      await screen.findByText('Agrees with the change in your bank accounts.'),
    ).toBeInTheDocument();
  });
});

describe('Budget vs actual', () => {
  it('makes this year’s budget from last year plus a percentage, then shows budget against actual', async () => {
    let made = false;
    const calls = mockApi({
      'GET /me': () =>
        json({
          data: {
            ...me,
            permissions: {
              ...me.permissions,
              companies: { c1: ['accounting.books.view', 'accounting.books.manage'] },
            },
          },
        }),
      'GET /accounting/books': () => json({ data: { ...books, can_manage: true } }),
      'GET /accounting/reports/profit-and-loss': () =>
        json({
          data: {
            from: '2026-03-01',
            to: '2026-08-31',
            compare_from: null,
            compare_to: null,
            sections: [],
            gross_profit_minor: 0,
            net_profit_minor: 0,
            compare_gross_minor: null,
            compare_net_minor: null,
          },
        }),
      'GET /accounting/budgets': () =>
        json({
          data: made
            ? [
                {
                  id: 'b1',
                  name: 'Budget for the year ending 28 February 2027',
                  year_from: '2026-03-01',
                },
              ]
            : [],
        }),
      'POST /accounting/budgets': () => {
        made = true;
        return json({ data: {} }, 201);
      },
      'GET /accounting/budgets/b1': () =>
        json({ data: { id: 'b1', name: 'Budget', year_from: '2026-03-01', months: [], rows: [] } }),
      'GET /accounting/budgets/b1/compare': () =>
        json({
          data: {
            from: '2026-03-01',
            to: '2026-05-31',
            rows: [
              {
                account_id: 'a1',
                code: '6500',
                name: 'Rent',
                type: 'expense',
                budget_minor: 1200000,
                actual_minor: 1500000,
                difference_minor: 300000,
                better: false,
              },
            ],
            income: { budget: 3000000, actual: 2500000 },
            costs: { budget: 1200000, actual: 1500000 },
            profit: { budget: 1800000, actual: 1000000 },
          },
        }),
    });
    renderRoutes([at('/accounting', <AccountingPage />)], '/accounting');
    await userEvent.click(await screen.findByRole('tab', { name: 'Reports' }));
    await userEvent.click(screen.getByRole('tab', { name: 'Budget vs actual' }));
    await userEvent.click(await screen.findByRole('button', { name: 'Make the budget' }));
    expect(await screen.findByText('over budget')).toBeInTheDocument();
    expect(screen.getByText('56% of plan')).toBeInTheDocument();
    const post = calls.find((r) => r.method === 'POST');
    expect(await post?.clone().json()).toEqual({
      company_id: 'c1',
      start: 'last_year',
      percent: 10,
    });
  });
});
