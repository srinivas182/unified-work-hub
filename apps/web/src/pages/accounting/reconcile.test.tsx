import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import type { BankAccountView, BooksView, ReconcileMonth } from '../../lib/accounting';
import { AccountingPage } from './AccountingPage';
import { BankFeedReturn } from './BankFeedReturn';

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
const books: BooksView = {
  books: {
    company_id: 'c1',
    industry: 'services',
    industry_name: 'Services',
    year_end_month: 2,
    currency: 'ZAR',
    starts_on: '2026-03-01',
    lock_date: null,
  },
  industries: [],
  years: [],
  can_manage: true,
  can_reopen: false,
};
const fnb: BankAccountView = {
  id: 'b1',
  company_id: 'c1',
  bank: 'fnb',
  bank_label: 'FNB',
  name: 'FNB Business',
  number_last4: '4417',
  account: { id: 'a1', code: '1000', name: 'Bank' },
  summary: {
    new: 0,
    matched: 2,
    ignored: 0,
    last_date: '2026-11-20',
    statement_balance_minor: 1187500,
  },
};
const month = (p: Partial<ReconcileMonth>): ReconcileMonth => ({
  month: '2026-11',
  label: 'November 2026',
  from: '2026-11-01',
  to: '2026-11-30',
  statement_balance_minor: 1187500,
  statement_balance_from: 'statement',
  books_balance_minor: 1137500,
  unpresented: [
    {
      entry_id: 'e1',
      number: 'J-000012',
      date: '2026-11-28',
      memo: 'Cheque 0012 to Plant Hire',
      amount_minor: -50000,
    },
  ],
  unpresented_minor: -50000,
  to_match: 0,
  to_match_minor: 0,
  left_out_minor: 0,
  matched: 2,
  auto_matched: 1,
  difference_minor: 0,
  reconciled: true,
  signed: null,
  ...p,
});
const base = {
  'GET /me': () => json({ data: me }),
  'GET /accounting/books': () => json({ data: books }),
  'GET /accounting/bank-accounts': () => json({ data: [fnb] }),
  'GET /accounting/bank-accounts/b1/lines': () => json({ data: [], meta: { total: 0, sure: 0 } }),
  'GET /accounting/bank-accounts/b1/months': () =>
    json({
      data: [
        { month: '2026-11', label: 'November 2026', to_match: 0, reconciled: true, signed: false },
      ],
    }),
};

async function openReconcile() {
  renderRoutes([at('/accounting', <AccountingPage />)], '/accounting');
  await userEvent.click(await screen.findByRole('tab', { name: 'Bank' }));
  await userEvent.click(await screen.findByRole('tab', { name: 'Reconcile a month' }));
}

describe('Reconcile', () => {
  it('shows the bank against the books with what explains the gap, and signs the month off', async () => {
    let signed = false;
    const calls = mockApi({
      ...base,
      'GET /accounting/bank-accounts/b1/feed': () =>
        json({ data: { available: false, feed: null } }),
      'GET /accounting/bank-accounts/b1/months/2026-11': () =>
        json({
          data: month(
            signed
              ? {
                  signed: {
                    by: 'u1',
                    at: '2026-12-24T10:00:00Z',
                    statement_balance_minor: 1187500,
                    note: 'Checked',
                  },
                }
              : {},
          ),
        }),
      'POST /accounting/bank-accounts/b1/months/2026-11/sign-off': () => {
        signed = true;
        return json({ data: month({}) }, 201);
      },
    });
    await openReconcile();
    expect(await screen.findByText('The bank and the books agree')).toBeInTheDocument();
    expect(screen.getByText(/Cheque 0012 to Plant Hire/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Connect Stitch under Integrations' })).toHaveAttribute(
      'href',
      '/integrations',
    );
    await userEvent.type(screen.getByRole('textbox', { name: 'Note' }), 'Checked');
    await userEvent.click(screen.getByRole('button', { name: /Sign off November 2026/ }));
    expect(await screen.findByText(/November 2026 is signed off/)).toBeInTheDocument();
    const post = calls.find((r) => r.method === 'POST');
    expect(await post?.clone().json()).toEqual({ statement_balance_minor: null, note: 'Checked' });
  });

  it('asks for the statement balance when the file had none and shows the difference to find', async () => {
    mockApi({
      ...base,
      'GET /accounting/bank-accounts/b1/feed': () =>
        json({ data: { available: true, feed: null } }),
      'GET /accounting/bank-accounts/b1/months/2026-11': (r) =>
        json({
          data:
            new URL(r.url).searchParams.get('statement_balance_minor') === '-25000'
              ? month({
                  statement_balance_minor: -25000,
                  statement_balance_from: 'entered',
                  difference_minor: 5000,
                  reconciled: false,
                })
              : month({
                  statement_balance_minor: null,
                  statement_balance_from: null,
                  difference_minor: null,
                  reconciled: false,
                }),
        }),
    });
    await openReconcile();
    expect(await screen.findByText('Type the statement balance to check')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Connect a bank feed' })).toBeInTheDocument();
    await userEvent.type(screen.getByRole('textbox', { name: 'Balance on the statement' }), '-250');
    expect(await screen.findByText('Difference to find')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Sign off November 2026/ })).toBeDisabled();
  });
});

describe('Bank feed return', () => {
  it('finishes linking the feed after the bank sign-in', async () => {
    const calls = mockApi({
      'POST /accounting/bank-feed/complete': () =>
        json({ data: { bank_account_id: 'b1', added: 2, auto_matched: 1 } }),
    });
    renderRoutes(
      [at('/accounting/bank-feed', <BankFeedReturn />)],
      '/accounting/bank-feed?code=abc&state=' + 'x'.repeat(40),
    );
    expect(
      await screen.findByText(/Connected. 2 transactions came in, 1 matched by themselves/),
    ).toBeInTheDocument();
    await waitFor(() => expect(calls.filter((r) => r.method === 'POST')).toHaveLength(1));
  });

  it('says plainly when the sign-in was cancelled', async () => {
    mockApi({});
    renderRoutes(
      [at('/accounting/bank-feed', <BankFeedReturn />)],
      '/accounting/bank-feed?error=access_denied',
    );
    expect(
      await screen.findByText('The bank sign-in was cancelled. Nothing was connected.'),
    ).toBeInTheDocument();
  });
});
