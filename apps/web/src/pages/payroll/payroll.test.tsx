import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import type { PayEmployee, PayItem } from '../../lib/payroll';
import { PayrollPage } from './PayrollPage';

afterEach(() => vi.unstubAllGlobals());

const me = {
  user: { id: 'u1', name: 'Zanele' },
  workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }] },
  memberships: [],
  permissions: {
    owner: false,
    group: [],
    companies: { c1: ['payroll.pay.manage'] },
    guest_company_ids: [],
  },
};
const item = (
  id: string,
  key: string,
  kind: PayItem['kind'],
  name: string,
  extra: Partial<PayItem> = {},
): PayItem => ({
  id,
  key,
  kind,
  name,
  sars_code: null,
  taxable_bp: 10000,
  uif: kind === 'earning',
  reduces_tax: false,
  calc: 'fixed',
  system: false,
  archived: false,
  ...extra,
});
const items = [
  item('i1', 'basic', 'earning', 'Basic salary', { sars_code: '3601', system: true }),
  item('i2', 'travel_allowance', 'earning', 'Travel allowance', {
    sars_code: '3701',
    taxable_bp: 8000,
    uif: false,
  }),
  item('i3', 'pension_employee', 'deduction', 'Pension fund', {
    calc: 'percent',
    reduces_tax: true,
  }),
];
const lerato: PayEmployee = {
  id: 'e1',
  staff_record_id: 's1',
  employee_number: 'E001',
  name: 'Lerato Mokoena',
  job_title: 'Field technician',
  basis: 'salary',
  frequency: 'monthly',
  salary_minor: 2500000,
  hourly_rate_minor: null,
  hours_per_week: 45,
  has_tax_number: true,
  id_last4: '4088',
  date_of_birth: '1988-04-12',
  medical_members: 2,
  bank: 'fnb',
  bank_name: 'FNB',
  bank_last4: '4417',
  bank_branch: '250655',
  bank_account_type: 'cheque',
  status: 'active',
  missing: [],
  items: [],
};
const sipho: PayEmployee = {
  ...lerato,
  id: 'e2',
  employee_number: 'E002',
  name: 'Sipho Dlamini',
  basis: 'hourly',
  salary_minor: null,
  hourly_rate_minor: 6500,
  missing: ['tax number', 'bank account'],
};

const settings = {
  pay_day: 25,
  paye_reference: null,
  uif_reference: null,
  sdl_reference: null,
  sdl: 'auto',
};
const slip = {
  tax_year: 2027,
  periods: 12,
  earnings: [
    { item_id: 'i1', key: 'basic', name: 'Basic salary', sars_code: '3601', amount_minor: 2500000 },
  ],
  deductions: [],
  employer: [],
  gross_minor: 2500000,
  taxable_minor: 2500000,
  retirement_minor: 0,
  paye_minor: 338100,
  uif_employee_minor: 17712,
  uif_employer_minor: 17712,
  sdl_minor: 0,
  deductions_minor: 0,
  net_minor: 2144188,
  cost_minor: 2517712,
  medical_credit_minor: 0,
  hourly_rate_minor: 12821,
  notes: [],
};

describe('Payroll', () => {
  it('lists people with what is still needed and puts staff on the payroll', async () => {
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /payroll/employees': () =>
        json({
          data: {
            employees: [lerato, sipho],
            not_on_payroll: [{ id: 's3', name: 'Thandi Nkosi', job_title: 'Admin' }],
          },
        }),
      'POST /payroll/employees': () =>
        json({ data: { ...lerato, id: 'e3', name: 'Thandi Nkosi' } }, 201),
    });
    renderRoutes([at('/payroll', <PayrollPage />)], '/payroll');
    expect(await screen.findByText('R 25 000.00 a month')).toBeInTheDocument();
    expect(screen.getByText('R 65.00 an hour')).toBeInTheDocument();
    expect(screen.getByText(/tax number, bank account/)).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: /Thandi Nkosi/ }));
    expect(screen.getByText('Put Thandi Nkosi on the payroll')).toBeInTheDocument();
    await userEvent.type(screen.getByLabelText('Salary a month (R)'), '18 500');
    await userEvent.type(screen.getByLabelText('ID number'), '8804125124088');
    await userEvent.click(screen.getByRole('button', { name: 'Put on the payroll' }));
    await waitFor(() => expect(seen.some((r) => r.method === 'POST')).toBe(true));
    const body = (await seen
      .find((r) => r.method === 'POST')!
      .clone()
      .json()) as Record<string, unknown>;
    expect(body).toMatchObject({
      company_id: 'c1',
      staff_record_id: 's3',
      basis: 'salary',
      salary_minor: 1850000,
      id_number: '8804125124088',
    });
    expect(body).not.toHaveProperty('date_of_birth');
  });

  it('shows sensitive numbers only by their last digits and sets regular earnings and deductions', async () => {
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /payroll/employees': () => json({ data: { employees: [lerato], not_on_payroll: [] } }),
      'GET /payroll/employees/e1': () => json({ data: lerato }),
      'GET /payroll/items': () => json({ data: items }),
      'PUT /payroll/employees/e1/items': () => json({ data: lerato }),
      'GET /payroll/settings': () => json({ data: settings }),
      'POST /payroll/employees/e1/preview': () => json({ data: slip }),
    });
    renderRoutes([at('/payroll', <PayrollPage />)], '/payroll');
    await userEvent.click(await screen.findByRole('button', { name: 'Lerato Mokoena' }));
    expect(
      await screen.findByText('On file (ends 4088). Type a new one to change it.'),
    ).toBeInTheDocument();
    expect(screen.getByPlaceholderText('••••4417')).toBeInTheDocument();
    await userEvent.selectOptions(await screen.findByLabelText('Add to earnings'), 'i2');
    await userEvent.type(screen.getByLabelText('Travel allowance amount'), '3500');
    await userEvent.selectOptions(screen.getByLabelText('Add to deductions'), 'i3');
    await userEvent.type(screen.getByLabelText('Pension fund percent of basic'), '7.5');
    await userEvent.click(screen.getByRole('button', { name: 'Save earnings and deductions' }));
    expect(await screen.findByText('Saved.')).toBeInTheDocument();
    const body = (await seen
      .find((r) => r.method === 'PUT')!
      .clone()
      .json()) as { items: unknown[] };
    expect(body.items).toEqual([
      { item_id: 'i2', amount_minor: 350000, percent_bp: null },
      { item_id: 'i3', amount_minor: null, percent_bp: 750 },
    ]);
  });

  it('shows the earnings and deductions with their tax rules', async () => {
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /payroll/employees': () => json({ data: { employees: [], not_on_payroll: [] } }),
      'GET /payroll/items': () => json({ data: items }),
    });
    renderRoutes([at('/payroll', <PayrollPage />)], '/payroll');
    expect(await screen.findByText('Nobody is on the payroll yet')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('tab', { name: 'Earnings and deductions' }));
    expect(await screen.findByText('80% taxed')).toBeInTheDocument();
    expect(screen.getByText('lowers taxable pay · % of basic')).toBeInTheDocument();
  });

  it('shows what someone would get, and works out overtime and a bonus', async () => {
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /payroll/employees': () => json({ data: { employees: [lerato], not_on_payroll: [] } }),
      'GET /payroll/employees/e1': () => json({ data: lerato }),
      'GET /payroll/items': () =>
        json({ data: [...items, item('i4', 'bonus', 'earning', 'Bonus')] }),
      'GET /payroll/settings': () => json({ data: settings }),
      'POST /payroll/employees/e1/preview': () => json({ data: slip }),
    });
    renderRoutes([at('/payroll', <PayrollPage />)], '/payroll');
    await userEvent.click(await screen.findByRole('button', { name: 'Lerato Mokoena' }));
    expect(await screen.findByText('R 21 441.88')).toBeInTheDocument();
    expect(screen.getByText('R 3 381.00')).toBeInTheDocument();
    await userEvent.type(screen.getByLabelText('Overtime hours (1.5×)'), '4');
    await userEvent.selectOptions(screen.getByLabelText('Once-off'), 'i4');
    await userEvent.type(screen.getByLabelText('Amount (R)'), '10000');
    await waitFor(async () => {
      const last = seen.filter((r) => r.url.endsWith('/preview')).at(-1)!;
      expect(await last.clone().json()).toMatchObject({
        overtime_hours: 4,
        extras: [{ item_id: 'i4', amount_minor: 1000000 }],
      });
    });
  });
});
