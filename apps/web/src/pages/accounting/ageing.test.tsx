import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import type { AgeingReport, BooksView } from '../../lib/accounting';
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
const report = (p: Partial<AgeingReport>): AgeingReport => ({
  side: 'debtors',
  as_at: '2026-10-20',
  basis: 'due',
  buckets: {
    current: 0,
    days_1_30: 230000,
    days_31_60: 360000,
    days_61_90: 115000,
    days_90_plus: 0,
  },
  total_minor: 705000,
  ledger_minor: 705000,
  other_postings: [],
  difference_minor: 0,
  rows: [
    {
      contact_id: 'cl1',
      name: 'Orlando Clinic',
      total_minor: 345000,
      buckets: {
        current: 0,
        days_1_30: 230000,
        days_31_60: 0,
        days_61_90: 115000,
        days_90_plus: 0,
      },
      oldest_days: 81,
      items: [
        {
          id: 'i1',
          number: 'EKA-INV-0001',
          kind: 'invoice',
          date: '2026-07-01',
          due_on: '2026-07-31',
          total_minor: 115000,
          owed_minor: 115000,
          days: 81,
          bucket: 'days_61_90',
          link: '/invoices/i1',
        },
      ],
    },
  ],
  ...p,
});

describe('Customers and suppliers', () => {
  it('shows how late each customer is, that it agrees with the books, and their account', async () => {
    const calls = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /accounting/books': () => json({ data: books }),
      'GET /accounting/ageing/debtors': (r) =>
        json({
          data: report({
            basis: new URL(r.url).searchParams.get('basis') === 'invoice' ? 'invoice' : 'due',
          }),
        }),
      'GET /accounting/ageing/debtors/cl1': () =>
        json({
          data: {
            side: 'debtors',
            contact_id: 'cl1',
            from: '2026-08-01',
            to: '2026-10-20',
            opening_minor: 115000,
            closing_minor: 345000,
            lines: [
              {
                date: '2026-09-10',
                number: 'J-000020',
                kind: 'invoice',
                memo: 'Invoice EKA-INV-0002 · Orlando Clinic',
                description: null,
                debit_minor: 230000,
                credit_minor: 0,
                balance_minor: 345000,
                entry_id: 'e1',
              },
            ],
          },
        }),
    });
    renderRoutes([at('/accounting', <AccountingPage />)], '/accounting');
    await userEvent.click(await screen.findByRole('tab', { name: 'Customers' }));
    expect(
      await screen.findByText('Agrees with Debtors in the books: R 7 050.00'),
    ).toBeInTheDocument();
    expect(screen.getByText('oldest 81 days late', { exact: false })).toBeInTheDocument();
    await userEvent.click(screen.getByRole('radio', { name: 'From the invoice date' }));
    expect(calls.some((r) => r.url.includes('basis=invoice'))).toBe(true);
    await userEvent.click(screen.getByRole('button', { name: 'Orlando Clinic' }));
    const panel = await screen.findByRole('complementary', { name: 'Orlando Clinic' });
    expect(within(panel).getByRole('link', { name: 'EKA-INV-0001' })).toHaveAttribute(
      'href',
      '/invoices/i1',
    );
    expect(await within(panel).findByText('Brought forward')).toBeInTheDocument();
    expect(within(panel).getByText('Invoice EKA-INV-0002 · Orlando Clinic')).toBeInTheDocument();
  });

  it('explains other postings and warns when the books disagree', async () => {
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /accounting/books': () => json({ data: books }),
      'GET /accounting/ageing/creditors': () =>
        json({
          data: report({
            side: 'creditors',
            ledger_minor: 690000,
            other_postings: [
              {
                kind: 'opening',
                label: 'Opening balances, not split by supplier',
                amount_minor: -10000,
              },
            ],
            difference_minor: -5000,
          }),
        }),
    });
    renderRoutes([at('/accounting', <AccountingPage />)], '/accounting');
    await userEvent.click(await screen.findByRole('tab', { name: 'Suppliers' }));
    expect(
      await screen.findByText(/R 50.00 apart from Creditors in the books/),
    ).toBeInTheDocument();
    expect(screen.getByText(/opening balances, not split by supplier/)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Download for Excel/ })).toBeInTheDocument();
  });

  it('emails a customer their statement, reminds about late invoices, and schedules monthly statements', async () => {
    const calls = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /accounting/books': () => json({ data: books }),
      'GET /accounting/ageing/debtors': () => json({ data: report({}) }),
      'GET /accounting/ageing/debtors/cl1': () =>
        json({
          data: {
            side: 'debtors',
            contact_id: 'cl1',
            from: '2026-08-01',
            to: '2026-10-20',
            opening_minor: 0,
            closing_minor: 345000,
            lines: [],
          },
        }),
      'GET /billing/statements/schedule': () => json({ data: { day: null } }),
      'PUT /billing/statements/schedule': () => json({ data: { day: 1 } }),
      'POST /billing/statements/send-all': () =>
        json({ data: { sent: 3, skipped: ['Acme Construction'] } }),
      'GET /billing/statements/cl1': () =>
        json({
          data: {
            client: 'Orlando Clinic',
            email: 'accounts@orlando.co.za',
            closing_minor: 345000,
          },
        }),
      'POST /billing/statements/cl1/send': () =>
        json({ data: { sent_to: 'accounts@orlando.co.za' } }),
      'POST /billing/invoices/i1/remind': () => json({ data: { channel: 'email' } }),
    });
    renderRoutes([at('/accounting', <AccountingPage />)], '/accounting');
    await userEvent.click(await screen.findByRole('tab', { name: 'Customers' }));
    await userEvent.click(
      await screen.findByRole('button', { name: /Email statements to everyone who owes/ }),
    );
    expect(
      await screen.findByText(/3 statements sent. No email address for Acme Construction/),
    ).toBeInTheDocument();
    await userEvent.selectOptions(
      screen.getByRole('combobox', { name: 'Send statements each month on' }),
      '1',
    );
    await waitFor(() => expect(calls.some((r) => r.method === 'PUT')).toBe(true));

    await userEvent.click(screen.getByRole('button', { name: 'Orlando Clinic' }));
    const panel = await screen.findByRole('complementary', { name: 'Orlando Clinic' });
    expect(await within(panel).findByDisplayValue('accounts@orlando.co.za')).toBeInTheDocument();
    await userEvent.click(within(panel).getByRole('button', { name: /Email the statement/ }));
    expect(
      await within(panel).findByText('Statement sent to accounts@orlando.co.za.'),
    ).toBeInTheDocument();
    await userEvent.click(
      within(panel).getByRole('button', { name: /Remind about 1 late invoice/ }),
    );
    expect(await within(panel).findByText('Reminder sent for 1 late invoice.')).toBeInTheDocument();
  });
});
