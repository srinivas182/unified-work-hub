import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { cleanPrn, efilingAmount, type Emp201Month } from '../../lib/payroll';
import { SarsView } from './SarsView';
import { BankPayments } from './BankPayments';

afterEach(() => vi.unstubAllGlobals());

const month: Emp201Month = {
  period: '2027-01',
  label: 'January 2027',
  due_on: '2027-02-05',
  runs: [{ id: 'r1', label: 'January 2027', pay_date: '2027-01-25' }],
  paye_minor: 676200,
  sdl_minor: 50000,
  uif_minor: 70848,
  eti_minor: 0,
  total_minor: 797048,
  references: { paye: '7000000006', sdl: 'L000000006', uif: 'U000000006' },
  submitted: null,
};

describe('SARS', () => {
  it('formats amounts for eFiling and cleans a typed reference', () => {
    expect(efilingAmount(797048)).toBe('7970.48');
    expect(cleanPrn(' 7000000006 lc2701 x01 ')).toBe('7000000006LC2701X01');
  });

  it('shows the EMP201 figures and records the payment reference', async () => {
    let body: unknown;
    mockApi({
      'GET /payroll/emp201': () => json({ data: [month] }),
      'PUT /payroll/emp201/2027-01': async (r) => {
        body = await r.json();
        return json({ data: month });
      },
    });
    renderRoutes([at('/', <SarsView companyId="c1" />)], '/');
    expect(await screen.findByText('EMP201 for January 2027')).toBeInTheDocument();
    expect(screen.getByText('R 6 762.00')).toBeInTheDocument();
    expect(screen.getAllByText('R 7 970.48').length).toBeGreaterThan(0);
    const button = screen.getByRole('button', { name: 'Mark as submitted' });
    expect(button).toBeDisabled();
    await userEvent.type(screen.getByLabelText(/payment reference/), '7000000006 lc2701 x01');
    await userEvent.click(button);
    await waitFor(() => expect(body).toEqual({ company_id: 'c1', prn: '7000000006LC2701X01' }));
  });

  it('warns when a later run changed a submitted month', async () => {
    mockApi({
      'GET /payroll/emp201': () =>
        json({
          data: [
            {
              ...month,
              submitted: {
                prn: '7000000006LC2701X01',
                at: '2027-01-27T09:00:00+02:00',
                total_minor: 700000,
                difference_minor: 97048,
              },
            },
          ],
        }),
    });
    renderRoutes([at('/', <SarsView companyId="c1" />)], '/');
    expect(await screen.findByText('Changed since submitting')).toBeInTheDocument();
    expect(screen.getByText(/changes this month by R 970.48/)).toBeInTheDocument();
  });

  it('offers the bank file and says who is left out', async () => {
    mockApi({
      'GET /payroll/runs/r1/bank-file': () =>
        json({
          data: {
            count: 2,
            total_minor: 4288376,
            missing: ['Lerato Dube'],
            reference: 'Ekasi Jan 27',
          },
        }),
    });
    const run = {
      id: 'r1',
      company_id: 'c1',
      frequency: 'monthly' as const,
      label: 'January 2027',
      period_start: '2027-01-01',
      period_end: '2027-01-31',
      pay_date: '2027-01-25',
      status: 'finalised' as const,
      number: 1,
      gross_minor: 5000000,
      paye_minor: 676200,
      uif_minor: 70848,
      sdl_minor: 50000,
      deductions_minor: 0,
      employer_minor: 0,
      net_minor: 4288376,
      cost_minor: 5085424,
      finalised_at: null,
      people: 2,
      approval: null,
      lines: [],
      issues: [],
    };
    renderRoutes([at('/', <BankPayments run={run} />)], '/');
    expect(
      await screen.findByText(/A bulk payment file for 2 people, R 42 883.76/),
    ).toBeInTheDocument();
    expect(screen.getByText(/no bank account: Lerato Dube/)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Bank payments file' })).toBeInTheDocument();
    expect(screen.getByText('5 February 2027')).toBeInTheDocument();
  });
});
