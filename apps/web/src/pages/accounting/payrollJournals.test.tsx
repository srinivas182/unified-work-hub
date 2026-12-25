import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { PayrollJournalsView } from './PayrollJournalsView';

afterEach(() => vi.unstubAllGlobals());

const accounts = [
  {
    id: 'a1',
    code: '6600',
    name: 'Salaries and wages',
    type: 'expense',
    subtype: 'expense',
    system: true,
    system_key: 'salaries',
    description: null,
  },
  {
    id: 'a2',
    code: '2300',
    name: 'PAYE, UIF and SDL owed',
    type: 'liability',
    subtype: 'payroll',
    system: true,
    system_key: 'payroll_taxes',
    description: null,
  },
  {
    id: 'a3',
    code: '2350',
    name: 'Salaries owed',
    type: 'liability',
    subtype: 'payroll',
    system: true,
    system_key: 'salaries_payable',
    description: null,
  },
];

describe('Payroll journals', () => {
  it('offers to connect SimplePay when it is not connected', async () => {
    mockApi({
      'GET /accounting/payroll-journals': () =>
        json({ data: { simplepay: false, source: null, clients: [], runs: [] } }),
    });
    renderRoutes([at('/', <PayrollJournalsView companyId="c1" canPost />)], '/');
    expect(await screen.findByRole('link', { name: /Connect SimplePay/ })).toBeInTheDocument();
    expect(screen.getByText('From another payroll')).toBeInTheDocument();
  });

  it('brings a SimplePay pay run in after checking where each line lands', async () => {
    let body: unknown;
    mockApi({
      'GET /accounting/payroll-journals': () =>
        json({
          data: {
            simplepay: true,
            source: { id: '4411', name: 'Ekasi iT (Pty) Ltd' },
            clients: [],
            runs: [
              {
                id: '87908',
                label: '31 Jan 2027',
                period_end: '2027-01-31',
                total_minor: 4138376,
                special: false,
                entry_id: null,
              },
            ],
          },
        }),
      'GET /accounting/payroll-journals/runs/87908': () =>
        json({
          data: {
            date: '2027-01-31',
            memo: 'SimplePay pay run, 31 Jan 2027',
            debits_minor: 5000000,
            credits_minor: 5000000,
            balanced: true,
            lines: [
              {
                side: 'debit',
                category: 'income',
                label: 'Basic Salary',
                key: 'debit: Basic Salary',
                amount_minor: 5000000,
                account_id: 'a1',
                account: '6600 Salaries and wages',
                remembered: false,
              },
              {
                side: 'credit',
                category: 'deduction',
                label: 'Tax (PAYE)',
                key: 'credit: Tax (PAYE)',
                amount_minor: 676200,
                account_id: 'a2',
                account: '2300',
                remembered: false,
              },
              {
                side: 'credit',
                category: 'nett',
                label: 'Nett Pay',
                key: 'credit: Nett Pay',
                amount_minor: 4323800,
                account_id: 'a2',
                account: '2300',
                remembered: false,
              },
            ],
          },
        }),
      'GET /accounting/accounts': () => json({ data: accounts }),
      'POST /accounting/payroll-journals/runs/87908': async (r) => {
        body = await r.json();
        return json({ data: { entry_id: 'e1', number: 'J-000042' } }, 201);
      },
    });
    renderRoutes([at('/', <PayrollJournalsView companyId="c1" canPost />)], '/');
    await userEvent.click(await screen.findByRole('button', { name: 'Bring in' }));
    expect(await screen.findByText('SimplePay pay run, 31 Jan 2027')).toBeInTheDocument();
    await waitFor(() =>
      expect(screen.getByLabelText('Account for Nett Pay')).toHaveDisplayValue(
        '2300 PAYE, UIF and SDL owed',
      ),
    );
    await userEvent.selectOptions(screen.getByLabelText('Account for Nett Pay'), 'a3');
    await userEvent.click(screen.getByRole('button', { name: 'Post to the books' }));
    expect(await screen.findByText('In the books as J-000042')).toBeInTheDocument();
    expect(body).toEqual({
      company_id: 'c1',
      mappings: {
        'debit: Basic Salary': 'a1',
        'credit: Tax (PAYE)': 'a2',
        'credit: Nett Pay': 'a3',
      },
    });
  });
});
