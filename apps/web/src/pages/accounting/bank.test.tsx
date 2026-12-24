import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import type {
  BankAccountView,
  BankLine,
  BooksView,
  StatementPreview,
  Suggestion,
} from '../../lib/accounting';
import { AccountingPage } from './AccountingPage';

afterEach(() => {
  vi.unstubAllGlobals();
  formCalls.length = 0;
});

// jsdom can't read File bytes inside a Request, so the statement form is checked at the sendForm call.
const formCalls = vi.hoisted(() => [] as { path: string; fields: Record<string, string> }[]);
const formReplies = vi.hoisted(() => ({}) as Record<string, unknown>);
vi.mock('../../lib/quotes', async (importOriginal) => {
  const actual = await importOriginal<typeof import('../../lib/quotes')>();
  return {
    ...actual,
    sendForm: vi.fn(async (path: string, body: FormData) => {
      const fields: Record<string, string> = {};
      body.forEach((v, k) => {
        fields[k] = typeof v === 'string' ? v : (v as File).name;
      });
      formCalls.push({ path, fields });
      const key = Object.keys(formReplies).find((k) => path.endsWith(k));
      return key ? formReplies[key] : { data: null };
    }),
  };
});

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
  summary: { new: 0, matched: 0, ignored: 0, last_date: null, statement_balance_minor: null },
};
const preview: StatementPreview = {
  format: 'csv',
  headers: ['Date', 'Amount', 'Balance', 'Description'],
  mapping: null,
  lines: [
    {
      date: '2026-11-03',
      description: 'ACME CONSTRUCTION INV-0042',
      reference: null,
      amount_minor: 1500000,
      balance_minor: 2500000,
      duplicate: false,
    },
    {
      date: '2026-11-05',
      description: 'CASH WITHDRAWAL FEE',
      reference: null,
      amount_minor: -5000,
      balance_minor: 2495000,
      duplicate: true,
    },
  ],
  errors: [],
  new: 1,
  duplicates: 1,
  date_from: '2026-11-03',
  date_to: '2026-11-05',
  shown: 2,
};

const line = (p: Partial<BankLine>): BankLine => ({
  id: 'l1',
  date: '2026-11-05',
  description: 'TRANSFER TO SAVINGS',
  reference: null,
  amount_minor: -100000,
  balance_minor: null,
  status: 'new',
  entry_id: null,
  note: null,
  best: null,
  ...p,
});
const suggestion = (p: Partial<Suggestion>): Suggestion => ({
  type: 'invoice',
  ref: 'i1',
  label: 'Payment for EKA-INV-0042 · Orlando Clinic',
  detail: 'Owed R 1 150.00',
  amount_minor: 115000,
  sure: true,
  score: 90,
  ...p,
});

async function openBank() {
  renderRoutes([at('/accounting', <AccountingPage />)], '/accounting');
  await userEvent.click(await screen.findByRole('tab', { name: 'Bank' }));
}

describe('Bank', () => {
  it('adds the first bank account by picking the bank and keeps only the last 4 digits', async () => {
    let added = false;
    const calls = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /accounting/books': () => json({ data: books }),
      'GET /accounting/bank-accounts': () => json({ data: added ? [fnb] : [] }),
      'GET /accounting/bank-accounts/b1/lines': () => json({ data: [], meta: { total: 0 } }),
      'POST /accounting/bank-accounts': () => {
        added = true;
        return json({ data: fnb }, 201);
      },
    });
    await openBank();
    expect(await screen.findByText('Add your business bank account')).toBeInTheDocument();
    await userEvent.click(screen.getByText('Capitec'));
    expect(screen.getByRole('textbox', { name: 'What you call it' })).toHaveValue(
      'Capitec Business',
    );
    await userEvent.type(screen.getByRole('textbox', { name: 'Last 4 digits' }), '4417');
    await userEvent.click(screen.getByRole('button', { name: 'Add bank account' }));
    expect(await screen.findByText(/No statement yet. Download one/)).toBeInTheDocument();
    const post = calls.find((r) => r.method === 'POST');
    expect(await post?.clone().json()).toMatchObject({
      bank: 'capitec',
      name: 'Capitec Business',
      number_last4: '4417',
    });
  });

  it('previews a statement, shows what is already here, and brings in only the new lines with an undo', async () => {
    const calls = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /accounting/books': () => json({ data: books }),
      'GET /accounting/bank-accounts': () => json({ data: [fnb] }),
      'GET /accounting/bank-accounts/b1/lines': () => json({ data: [], meta: { total: 0 } }),
      'DELETE /accounting/bank-imports/i1': () => json({ data: { removed: 1 } }),
    });
    formReplies['/preview'] = { data: preview };
    formReplies['/import'] = {
      data: {
        id: 'i1',
        source: 'csv',
        file_name: 'nov.csv',
        added: 1,
        duplicates: 1,
        date_from: null,
        date_to: null,
        created_at: '',
      },
    };
    await openBank();
    await userEvent.click(await screen.findByRole('button', { name: /Bring in a statement/ }));
    const panel = screen.getByRole('complementary', { name: 'Bring in a statement' });
    await userEvent.upload(
      within(panel).getByLabelText('Statement file'),
      new File(['Date,Amount'], 'nov.csv', { type: 'text/csv' }),
    );
    expect(await within(panel).findByText('1 new transaction')).toBeInTheDocument();
    expect(within(panel).getByText('Already here')).toBeInTheDocument();
    await userEvent.click(within(panel).getByRole('button', { name: 'Bring in 1 transaction' }));
    expect(
      await screen.findByText(/1 new transaction brought in; 1 already here were skipped/),
    ).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Undo' }));
    expect(calls.some((r) => r.method === 'DELETE')).toBe(true);
  });

  it('asks which columns are which when it can’t tell, and sends the choice', async () => {
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /accounting/books': () => json({ data: books }),
      'GET /accounting/bank-accounts': () => json({ data: [fnb] }),
      'GET /accounting/bank-accounts/b1/lines': () => json({ data: [], meta: { total: 0 } }),
    });
    formReplies['/preview'] = {
      data: {
        ...preview,
        headers: ['Code', 'When', 'How much'],
        lines: [],
        new: 0,
        duplicates: 0,
        shown: 0,
      },
    };
    await openBank();
    await userEvent.click(await screen.findByRole('button', { name: /Bring in a statement/ }));
    await userEvent.upload(screen.getByLabelText('Statement file'), new File(['x'], 'odd.csv'));
    expect(await screen.findByText('Which columns are which?')).toBeInTheDocument();
    await userEvent.selectOptions(screen.getByRole('combobox', { name: 'Date' }), 'When');
    await userEvent.selectOptions(
      screen.getByRole('combobox', { name: 'Amount (in and out)' }),
      'How much',
    );
    await userEvent.click(screen.getByRole('button', { name: 'Read it again' }));
    const last = formCalls.at(-1);
    expect(last?.path).toBe('accounting/bank-accounts/b1/preview');
    expect(last?.fields).toMatchObject({
      file: 'odd.csv',
      'mapping[date]': '1',
      'mapping[amount]': '2',
    });
  });

  it('leaves a line out with a reason in one tap', async () => {
    const calls = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /accounting/books': () => json({ data: books }),
      'GET /accounting/accounts': () => json({ data: [] }),
      'GET /accounting/bank-accounts': () =>
        json({ data: [{ ...fnb, summary: { ...fnb.summary, new: 1 } }] }),
      'GET /accounting/bank-accounts/b1/lines': () =>
        json({ data: [line({})], meta: { total: 1, sure: 0 } }),
      'GET /accounting/bank-lines/l1/suggestions': () => json({ data: [] }),
      'POST /accounting/bank-lines/l1/ignore': () => json({ data: {} }),
    });
    await openBank();
    expect(await screen.findByText('1 to match')).toBeInTheDocument();
    await userEvent.click(await screen.findByRole('button', { name: 'Find a match' }));
    await userEvent.click(
      await screen.findByRole('button', { name: 'Leave this line out of matching' }),
    );
    await userEvent.click(
      screen.getByRole('button', { name: 'Transfer between our own accounts' }),
    );
    await waitFor(() => expect(calls.some((r) => r.method === 'POST')).toBe(true));
    const post = calls.find((r) => r.method === 'POST');
    expect(await post?.clone().json()).toEqual({ note: 'Transfer between our own accounts' });
  });

  it('shows the best match on each line, matches it in one press, and matches all the sure ones', async () => {
    const calls = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /accounting/books': () => json({ data: books }),
      'GET /accounting/bank-accounts': () =>
        json({ data: [{ ...fnb, summary: { ...fnb.summary, new: 2 } }] }),
      'GET /accounting/bank-accounts/b1/lines': () =>
        json({
          data: [
            line({
              id: 'l1',
              description: 'MAGTAPE CREDIT ORLANDO CLINIC EKA-INV-0042',
              amount_minor: 115000,
              best: suggestion({ sure: true }),
            }),
            line({
              id: 'l2',
              description: 'EFT CREDIT',
              amount_minor: 115000,
              best: suggestion({
                sure: false,
                ref: 'i2',
                label: 'Payment for EKA-INV-0043 · Orlando Clinic',
              }),
            }),
          ],
          meta: { total: 2, sure: 1 },
        }),
      'POST /accounting/bank-lines/l2/match': () => json({ data: { status: 'matched' } }),
      'POST /accounting/bank-accounts/b1/match-sure': () => json({ data: { matched: 1 } }),
    });
    await openBank();
    expect(await screen.findByText(/Sure:/)).toBeInTheDocument();
    expect(screen.getByText(/Maybe:/)).toBeInTheDocument();
    await userEvent.click(
      screen.getByRole('button', { name: 'Match: Payment for EKA-INV-0043 · Orlando Clinic' }),
    );
    const post = calls.find((r) => r.url.endsWith('/l2/match'));
    expect(await post?.clone().json()).toEqual({ type: 'invoice', ref: 'i2' });
    await userEvent.click(screen.getByRole('button', { name: /Match the 1 sure ones/ }));
    expect(await screen.findByText(/1 line matched/)).toBeInTheDocument();
  });

  it('puts a line to an account with VAT and saves a rule from the first words', async () => {
    const calls = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /accounting/books': () => json({ data: books }),
      'GET /accounting/accounts': () =>
        json({
          data: [
            {
              id: 'a1',
              code: '1000',
              name: 'Bank',
              type: 'asset',
              subtype: 'bank',
              system: true,
              system_key: 'bank',
              description: null,
              intercompany: false,
              archived: false,
            },
            {
              id: 'a6',
              code: '6300',
              name: 'Telephone and internet',
              type: 'expense',
              subtype: 'expense',
              system: false,
              system_key: null,
              description: null,
              intercompany: false,
              archived: false,
            },
          ],
        }),
      'GET /accounting/bank-accounts': () =>
        json({ data: [{ ...fnb, summary: { ...fnb.summary, new: 1 } }] }),
      'GET /accounting/bank-accounts/b1/lines': () =>
        json({
          data: [line({ description: 'DEBIT ORDER TELKOM 0821234567', amount_minor: -129900 })],
          meta: { total: 1, sure: 0 },
        }),
      'GET /accounting/bank-lines/l1/suggestions': () => json({ data: [] }),
      'POST /accounting/bank-lines/l1/match': () => json({ data: { status: 'matched' } }),
    });
    await openBank();
    await userEvent.click(await screen.findByRole('button', { name: 'Find a match' }));
    const panel = await screen.findByRole('complementary', { name: 'Match this line' });
    expect(await within(panel).findByText(/no supplier invoice is unpaid/)).toBeInTheDocument();
    expect(within(panel).getByRole('textbox', { name: 'Lines with' })).toHaveValue(
      'DEBIT ORDER TELKOM',
    );
    await userEvent.selectOptions(
      within(panel).getByRole('combobox', { name: 'What it was spent on' }),
      'a6',
    );
    await userEvent.click(within(panel).getByRole('checkbox', { name: /includes VAT/ }));
    await userEvent.click(within(panel).getByRole('button', { name: 'Put it there' }));
    const post = calls.find((r) => r.method === 'POST');
    expect(await post?.clone().json()).toEqual({
      type: 'account',
      account_id: 'a6',
      vat: true,
      rule: { contains: 'DEBIT ORDER TELKOM' },
    });
  });
});
