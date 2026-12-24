import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import type { BooksView, VatReturnView } from '../../lib/accounting';
import { AccountingPage } from './AccountingPage';

afterEach(() => vi.unstubAllGlobals());

const me = {
  user: { id: 'u1', name: 'Zanele' },
  workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }] },
  memberships: [],
  permissions: {
    owner: false,
    group: [],
    companies: {
      c1: ['accounting.books.view', 'accounting.books.manage', 'accounting.journals.post'],
    },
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
const categories = {
  A: 'Every two months, ending January…',
  B: 'Every two months, ending February…',
  C: 'Every month',
};
const ret: VatReturnView = {
  from: '2026-09-01',
  to: '2026-10-31',
  label: 'September – October 2026',
  fields: {
    f1: 333500,
    f1a: 0,
    f2: 50000,
    f2a: 0,
    f3: 20000,
    f4: 43500,
    f4a: 0,
    f13: 43500,
    f14: 150000,
    f14a: 0,
    f15: 6000,
    f15a: 0,
    f19: 156000,
    f20: -112500,
  },
  checks: [
    { ok: true, text: 'Field 4 is 15/115 of field 1, give or take rounding on each invoice.' },
  ],
  documents: { output: [], input: [] },
  submitted: null,
};

describe('VAT201', () => {
  it('asks how often VAT is submitted, then shows the return with the SARS field numbers and marks it submitted', async () => {
    let category: string | null = null;
    let submitted = false;
    const calls = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /accounting/books': () => json({ data: books }),
      'GET /accounting/vat': () =>
        json({
          data: {
            category,
            categories,
            periods: category
              ? [
                  {
                    from: '2026-09-01',
                    to: '2026-10-31',
                    label: 'September – October 2026',
                    submitted,
                    due: '2026-11-30',
                    payable_minor: submitted ? -112500 : null,
                  },
                ]
              : [],
          },
        }),
      'PUT /accounting/vat/category': () => {
        category = 'B';
        return json({
          data: {
            category,
            categories,
            periods: [
              {
                from: '2026-09-01',
                to: '2026-10-31',
                label: 'September – October 2026',
                submitted: false,
                due: '2026-11-30',
                payable_minor: null,
              },
            ],
          },
        });
      },
      'GET /accounting/vat/2026-10-31': () => json({ data: ret }),
      'POST /accounting/vat/2026-10-31/submit': () => {
        submitted = true;
        return json(
          {
            data: {
              ...ret,
              submitted: {
                at: '2026-11-05T09:00:00Z',
                by: 'u1',
                reference: 'eFiling 123',
                fields: ret.fields,
              },
            },
          },
          201,
        );
      },
    });
    renderRoutes([at('/accounting', <AccountingPage />)], '/accounting');
    await userEvent.click(await screen.findByRole('tab', { name: 'VAT' }));
    await userEvent.click(await screen.findByRole('button', { name: /Category B/ }));
    expect(await screen.findByText('VAT201 · September – October 2026')).toBeInTheDocument();
    expect(screen.getByText('SARS owes you')).toBeInTheDocument();
    expect(screen.getByText('R 1 125.00')).toBeInTheDocument();
    expect(screen.getByText('Total input tax')).toBeInTheDocument();
    await userEvent.type(screen.getByRole('textbox', { name: 'eFiling reference' }), 'eFiling 123');
    await userEvent.click(screen.getByRole('button', { name: /I’ve submitted it on eFiling/ }));
    expect(await screen.findByText(/Submitted on/)).toBeInTheDocument();
    await waitFor(() => expect(calls.some((r) => r.method === 'POST')).toBe(true));
    const post = calls.find((r) => r.method === 'POST');
    expect(await post?.clone().json()).toEqual({ company_id: 'c1', reference: 'eFiling 123' });
  });
});
