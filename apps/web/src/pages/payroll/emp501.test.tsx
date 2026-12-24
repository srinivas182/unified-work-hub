import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { currentReconciliation, type Emp501 } from '../../lib/payroll';
import { Emp501View } from './Emp501View';

afterEach(() => vi.unstubAllGlobals());

const base: Emp501 = {
  year: 2027,
  kind: 'annual',
  period: '202702',
  from: '2026-03-01',
  to: '2027-02-28',
  label: 'Annual, 1 Mar 2026 to 28 Feb 2027',
  due: '2027-05-31',
  employer_problems: [],
  certificates: [
    {
      employee_id: 'e1',
      employee_number: 'E001',
      name: 'Thabo Nkosi',
      type: 'IRP5',
      certificate: '70000000062027020000000000E001',
      gross_minor: 30000000,
      paye_minor: 4057200,
      uif_minor: 425088,
      sdl_minor: 0,
      periods: 12,
      problems: [],
    },
    {
      employee_id: 'e2',
      employee_number: 'E002',
      name: 'Lerato Dube',
      type: 'IT3(a)',
      certificate: '70000000062027020000000000E002',
      gross_minor: 8400000,
      paye_minor: 0,
      uif_minor: 168000,
      sdl_minor: 0,
      periods: 12,
      problems: ['home address (street and postal code)'],
    },
  ],
  totals: { paye_minor: 4057200, uif_minor: 593088, sdl_minor: 0, total_minor: 4650288 },
  declared: { months: 12, total_minor: 4650288, difference_minor: 0 },
  ready: false,
};

describe('EMP501', () => {
  it('picks the reconciliation that is due next', () => {
    expect(currentReconciliation(new Date(2027, 4, 10))).toEqual({ year: 2027, kind: 'annual' });
    expect(currentReconciliation(new Date(2026, 9, 1))).toEqual({ year: 2027, kind: 'interim' });
    expect(currentReconciliation(new Date(2027, 0, 15))).toEqual({ year: 2027, kind: 'annual' });
    expect(currentReconciliation(new Date(2026, 11, 25))).toEqual({ year: 2027, kind: 'annual' });
  });

  it('shows the certificates, what is missing, and blocks the file until it is fixed', async () => {
    mockApi({ 'GET /payroll/emp501': () => json({ data: base }) });
    renderRoutes([at('/', <Emp501View companyId="c1" />)], '/');
    expect(await screen.findByText('1 IRP5 · 1 IT3(a)')).toBeInTheDocument();
    expect(screen.getByText('Matches the certificates.')).toBeInTheDocument();
    expect(screen.getByText(/home address \(street and postal code\)/)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /File for e@syFile/ })).toBeDisabled();
  });

  it('says when everything is ready and the totals differ from the EMP201s', async () => {
    mockApi({
      'GET /payroll/emp501': () =>
        json({
          data: {
            ...base,
            ready: true,
            certificates: base.certificates.map((c) => ({ ...c, problems: [] })),
            declared: { months: 11, total_minor: 4300000, difference_minor: 350288 },
          },
        }),
    });
    renderRoutes([at('/', <Emp501View companyId="c1" />)], '/');
    expect(await screen.findByText('Everything SARS needs is here.')).toBeInTheDocument();
    expect(screen.getByText(/R 3 502.88 more on the certificates/)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /File for e@syFile/ })).toBeEnabled();
  });
});
