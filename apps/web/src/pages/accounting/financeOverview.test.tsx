import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { shortRands, type FinanceDashboard } from '../../lib/accounting';
import { FinanceOverview } from './FinanceOverview';

afterEach(() => vi.unstubAllGlobals());

const month = (m: string, label: string, income: number, costs: number, payroll = 0) => ({
  month: m,
  label,
  income_minor: income,
  costs_minor: costs,
  profit_minor: income - costs,
  payroll_minor: payroll,
});
const d: FinanceDashboard = {
  as_at: '2026-11-20',
  cash: {
    total_minor: 8500000,
    accounts: [{ name: 'Bank', balance_minor: 8500000 }],
    months_covered: 17,
  },
  owed_to_you: {
    total_minor: 345000,
    overdue_minor: 115000,
    over_60_minor: 115000,
    top: [{ name: 'Orlando Clinic', total_minor: 345000, oldest_days: 128 }],
  },
  you_owe: { total_minor: 0, overdue_minor: 0 },
  sars: { payroll_minor: 373524, payroll_due: '2026-12-07', vat_minor: 45000 },
  staff: { salaries_owed_minor: 2144188, deductions_owed_minor: 0 },
  months: [month('2026-10', 'Oct', 0, 0), month('2026-11', 'Nov', 200000, 2517712, 2517712)],
  year: { from: '2026-03-01', profit_minor: -3717712 },
  issues: 0,
};

describe('Finance overview', () => {
  it('reads short rands for chart axes', () => {
    expect(shortRands(125000000)).toBe('R1.3m');
    expect(shortRands(4800000)).toBe('R48k');
    expect(shortRands(-50000)).toBe('-R500');
  });

  it('answers the first questions with one number each and links to the detail', async () => {
    mockApi({ 'GET /accounting/dashboard': () => json({ data: d }) });
    const open = vi.fn();
    renderRoutes([at('/', <FinanceOverview companyId="c1" onOpen={open} />)], '/');
    expect(await screen.findByText('R 85 000.00')).toBeInTheDocument();
    expect(screen.getByText(/About 17 months of costs/)).toBeInTheDocument();
    expect(screen.getByText('R 1 150.00 overdue, R 1 150.00 for over 60 days')).toBeInTheDocument();
    expect(
      screen.getByText(/PAYE, UIF and SDL R 3 735.24 by 7 December 2026 · VAT R 450.00/),
    ).toBeInTheDocument();
    expect(screen.getByText('Oldest 128 days overdue')).toBeInTheDocument();
    expect(
      screen.getByRole('group', {
        name: /Income and costs, last 12 months: Income R2k, Costs R25k/,
      }),
    ).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Chase payments →' }));
    expect(open).toHaveBeenCalledWith('debtors');
  });
});
