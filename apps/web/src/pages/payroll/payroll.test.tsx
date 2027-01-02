import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import type { PayEmployee, PayItem, PayRun } from '../../lib/payroll';
import { MyPayslips } from './MyPayslips';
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
    await userEvent.click(await screen.findByRole('tab', { name: 'People' }));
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
    await userEvent.click(await screen.findByRole('tab', { name: 'People' }));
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

  it('shows a bank change waiting for a second person, who approves it (54C)', async () => {
    let current: PayEmployee = {
      ...lerato,
      pending_bank: {
        bank_name: 'Capitec',
        last4: '7890',
        requested_at: '2027-01-04T09:00:00+02:00',
        mine: false,
      },
    };
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /payroll/employees': () => json({ data: { employees: [lerato], not_on_payroll: [] } }),
      'GET /payroll/employees/e1': () => json({ data: current }),
      'GET /payroll/items': () => json({ data: items }),
      'GET /payroll/settings': () => json({ data: settings }),
      'POST /payroll/employees/e1/preview': () => json({ data: slip }),
      'POST /payroll/employees/e1/bank/approve': () => {
        current = { ...lerato, bank_name: 'Capitec', bank_last4: '7890', pending_bank: null };
        return json({ data: current });
      },
    });
    renderRoutes([at('/payroll', <PayrollPage />)], '/payroll');
    await userEvent.click(await screen.findByRole('tab', { name: 'People' }));
    await userEvent.click(await screen.findByRole('button', { name: 'Lerato Mokoena' }));
    const card = await screen.findByText('New bank details waiting for a second person');
    expect(card.closest('[role="status"]')).toHaveTextContent(
      'Capitec, account ending 7890. Pay still goes to the account ending 4417 until this is approved.',
    );
    expect(
      screen.getByText(/phone the employee on the number you already have/),
    ).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Approve new account' }));
    await waitFor(() =>
      expect(
        screen.queryByText('New bank details waiting for a second person'),
      ).not.toBeInTheDocument(),
    );
    expect(seen.some((r) => r.url.endsWith('/bank/approve'))).toBe(true);
  });

  it('warns while SARS’s new tax tables aren’t loaded', async () => {
    const notice =
      'These are last year’s tax tables; SARS hasn’t published the new ones yet. Check your payslips once they’re loaded.';
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /payroll/employees': () => json({ data: { employees: [], not_on_payroll: [] } }),
      'GET /payroll/items': () => json({ data: items }),
      'GET /payroll/settings': () => json({ data: { ...settings, tax_tables_notice: notice } }),
    });
    renderRoutes([at('/payroll', <PayrollPage />)], '/payroll');
    expect(await screen.findByText(notice)).toBeInTheDocument();
  });

  it('shows the earnings and deductions with their tax rules', async () => {
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /payroll/employees': () => json({ data: { employees: [], not_on_payroll: [] } }),
      'GET /payroll/items': () => json({ data: items }),
    });
    renderRoutes([at('/payroll', <PayrollPage />)], '/payroll');
    expect(await screen.findByText('Add people’s pay first')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('tab', { name: 'People' }));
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
    await userEvent.click(await screen.findByRole('tab', { name: 'People' }));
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

  it('starts a pay run, flags what to check, updates a payslip and finalises', async () => {
    const line = (id: string, name: string, extra = {}) => ({
      id,
      employee_id: id === 'l1' ? 'e1' : 'e2',
      employee_number: id === 'l1' ? 'E001' : 'E002',
      name,
      inputs: {},
      payslip: slip,
      gross_minor: 2500000,
      net_minor: 2144188,
      previous_net_minor: null,
      ...extra,
    });
    const run: PayRun = {
      id: 'r1',
      company_id: 'c1',
      frequency: 'monthly',
      label: 'January 2027',
      period_start: '2027-01-01',
      period_end: '2027-01-31',
      pay_date: '2027-01-25',
      status: 'draft',
      number: null,
      gross_minor: 5000000,
      paye_minor: 676200,
      uif_minor: 70848,
      sdl_minor: 0,
      deductions_minor: 0,
      employer_minor: 0,
      net_minor: 4288376,
      cost_minor: 5035424,
      finalised_at: null,
      people: 2,
      approval: null,
      lines: [
        line('l1', 'Lerato Mokoena', { previous_net_minor: 2000000 }),
        line('l2', 'Sipho Dlamini'),
      ],
      issues: [
        {
          line_id: 'l2',
          name: 'Sipho Dlamini',
          blocking: false,
          message: 'No bank account: pay them another way, or add it under People.',
        },
      ],
    };
    let bodies: unknown[] = [];
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /payroll/runs': () => json({ data: [] }),
      'GET /payroll/settings': () => json({ data: settings }),
      'GET /payroll/items': () => json({ data: items }),
      'GET /payroll/employees': () =>
        json({ data: { employees: [lerato, { ...sipho, basis: 'salary' }], not_on_payroll: [] } }),
      'POST /payroll/runs': () => json({ data: run }, 201),
      'GET /payroll/runs/r1': () => json({ data: run }),
      'PUT /payroll/payslips/l2': async (r) => {
        bodies = [...bodies, await r.json()];
        return json({ data: { ...run, net_minor: 4300000 } });
      },
      'POST /payroll/runs/r1/finalise': () =>
        json({ data: { ...run, status: 'finalised', number: 1, issues: [] } }),
    });
    renderRoutes([at('/payroll', <PayrollPage />)], '/payroll');
    expect(await screen.findByText('Run your first payroll')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Work out pay for 2 people' }));
    expect(await screen.findByRole('heading', { name: /January 2027/ })).toBeInTheDocument();
    expect(screen.getByText('R 42 883.76')).toBeInTheDocument();
    expect(screen.getByText(/due by 5 February 2027/)).toBeInTheDocument();
    expect(screen.getByText(/\+R 1 441.88 on last time/)).toBeInTheDocument();
    const check = screen.getByRole('region', { name: 'Check before paying' });
    await userEvent.click(within(check).getByRole('button', { name: 'Sipho Dlamini' }));
    await userEvent.type(screen.getByLabelText('Overtime hours (1.5×)'), '4');
    await userEvent.click(screen.getByRole('button', { name: 'Update payslip' }));
    await waitFor(() => expect(bodies).toHaveLength(1));
    expect(bodies[0]).toMatchObject({ overtime_hours: 4, extras: [] });
    await userEvent.click(screen.getByRole('button', { name: 'Finalise' }));
    expect(screen.getByText(/The message has no amounts/)).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: /Yes, finalise and pay/ }));
    expect(await screen.findByText(/Posted to the books/)).toBeInTheDocument();
    expect(seen.some((r) => r.url.endsWith('/payroll/runs/r1/finalise'))).toBe(true);
  });
});

describe('My payslips', () => {
  it('lists my payslips newest first and shows the breakdown', async () => {
    mockApi({
      'GET /payroll/my-payslips': () =>
        json({
          data: [
            {
              id: 'l1',
              company: 'Ekasi iT Solutions',
              label: 'January 2027',
              pay_date: '2027-01-25',
              gross_minor: 2500000,
              net_minor: 2144188,
              paye_minor: 338100,
            },
          ],
        }),
      'GET /payroll/payslips/l1': () =>
        json({
          data: {
            id: 'l1',
            name: 'Lerato Mokoena',
            label: 'January 2027',
            pay_date: '2027-01-25',
            payslip: slip,
          },
        }),
    });
    renderRoutes([at('/my-payslips', <MyPayslips />)], '/my-payslips');
    expect(await screen.findByRole('heading', { name: 'January 2027' })).toBeInTheDocument();
    expect(screen.getByText('PAYE (income tax)')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Save as PDF' })).toBeInTheDocument();
  });

  it('says when there are none yet', async () => {
    mockApi({ 'GET /payroll/my-payslips': () => json({ data: [] }) });
    renderRoutes([at('/my-payslips', <MyPayslips />)], '/my-payslips');
    expect(await screen.findByText('No payslips yet')).toBeInTheDocument();
  });
});

describe('Pay run approvals and timesheets', () => {
  it('asks for approval when the company needs it, and shows hours from timesheets', async () => {
    const slipLine = {
      id: 'l1',
      employee_id: 'e2',
      employee_number: 'E002',
      name: 'Sipho Dlamini',
      inputs: {
        from_time: {
          hours: 80,
          overtime_hours: 5,
          unpaid_days: null,
          paid_leave: [{ name: 'Annual leave', days: 2 }],
          waiting_weeks: [],
          waiting_leave_days: 0,
          linked: true,
        },
      },
      payslip: slip,
      gross_minor: 525000,
      net_minor: 500000,
      previous_net_minor: null,
    };
    const run = {
      id: 'r1',
      company_id: 'c1',
      frequency: 'monthly',
      label: 'January 2027',
      period_start: '2027-01-01',
      period_end: '2027-01-31',
      pay_date: '2027-01-29',
      status: 'draft',
      number: null,
      gross_minor: 525000,
      paye_minor: 0,
      uif_minor: 10500,
      sdl_minor: 0,
      deductions_minor: 0,
      employer_minor: 0,
      net_minor: 500000,
      cost_minor: 530250,
      finalised_at: null,
      people: 1,
      approval: null,
      needs_approval: true,
      lines: [slipLine],
      issues: [],
    };
    const seen = mockApi({
      'GET /me': () => json({ data: me }),
      'GET /payroll/runs/r1': () => json({ data: run }),
      'GET /payroll/items': () => json({ data: items }),
      'GET /payroll/employees': () => json({ data: { employees: [sipho], not_on_payroll: [] } }),
      'POST /payroll/runs/r1/approval': () => json({ data: { ...run, approval: 'waiting' } }),
    });
    window.history.replaceState(null, '', '/payroll?run=r1');
    renderRoutes([at('/payroll', <PayrollPage />)], '/payroll?run=r1');
    expect(
      await screen.findByText('80 h from timesheets, 5 h overtime · Annual leave 2 days'),
    ).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Finalise' })).not.toBeInTheDocument();
    expect(screen.getByText('Approve')).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Ask for approval' }));
    expect(await screen.findByText('Waiting for approval')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Take back the request' })).toBeInTheDocument();
    expect(seen.some((r) => r.url.endsWith('/payroll/runs/r1/approval'))).toBe(true);
    window.history.replaceState(null, '', '/');
  });

  it('undoes a finalised run with a reason, and says why when it can’t (Batch C)', async () => {
    const run = {
      id: 'r1',
      company_id: 'c1',
      frequency: 'monthly',
      label: 'January 2027',
      period_start: '2027-01-01',
      period_end: '2027-01-31',
      pay_date: '2027-01-29',
      status: 'finalised',
      number: 3,
      gross_minor: 525000,
      paye_minor: 0,
      uif_minor: 10500,
      sdl_minor: 0,
      deductions_minor: 0,
      employer_minor: 0,
      net_minor: 500000,
      cost_minor: 530250,
      finalised_at: '2027-01-20T09:00:00Z',
      people: 1,
      approval: null,
      lines: [],
      issues: [],
      undo: { allowed: true, reason: null },
    };
    let reason: string | undefined;
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /payroll/runs/r1': () => json({ data: run }),
      'GET /payroll/runs/r1/bank-file': () =>
        json({ data: { count: 1, total_minor: 500000, missing: [], reference: 'EKASI SALARY' } }),
      'GET /payroll/items': () => json({ data: items }),
      'GET /payroll/employees': () => json({ data: { employees: [sipho], not_on_payroll: [] } }),
      'POST /payroll/runs/r1/undo': async (r) => {
        reason = ((await r.json()) as { reason: string }).reason;
        return json({ data: { ...run, status: 'draft', undo: null } });
      },
    });
    window.history.replaceState(null, '', '/payroll?run=r1');
    renderRoutes([at('/payroll', <PayrollPage />)], '/payroll?run=r1');
    await userEvent.click(await screen.findByRole('button', { name: 'Undo this pay run' }));
    const dialog = screen.getByRole('dialog', { name: 'Undo this pay run' });
    await userEvent.click(within(dialog).getByRole('button', { name: 'Yes, undo it' }));
    expect(
      (await within(dialog).findAllByText(/Say why you’re undoing it/)).length,
    ).toBeGreaterThan(0);
    await userEvent.type(within(dialog).getByRole('textbox'), 'Sipho’s overtime was wrong');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Yes, undo it' }));
    await waitFor(() => expect(reason).toBe('Sipho’s overtime was wrong'));
    expect(await screen.findByRole('button', { name: 'Finalise' })).toBeInTheDocument();
    window.history.replaceState(null, '', '/');
  });

  it('says plainly why a run can’t be undone', async () => {
    const run = {
      id: 'r1',
      company_id: 'c1',
      frequency: 'monthly',
      label: 'January 2027',
      period_start: '2027-01-01',
      period_end: '2027-01-31',
      pay_date: '2027-01-29',
      status: 'finalised',
      number: 3,
      gross_minor: 1,
      paye_minor: 0,
      uif_minor: 0,
      sdl_minor: 0,
      deductions_minor: 0,
      employer_minor: 0,
      net_minor: 1,
      cost_minor: 1,
      finalised_at: null,
      people: 0,
      approval: null,
      lines: [],
      issues: [],
      undo: {
        allowed: false,
        reason: 'Payslips were already emailed to staff on 20 January at 09:10.',
      },
    };
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /payroll/runs/r1': () => json({ data: run }),
      'GET /payroll/runs/r1/bank-file': () =>
        json({ data: { count: 0, total_minor: 0, missing: [], reference: 'X' } }),
      'GET /payroll/items': () => json({ data: items }),
      'GET /payroll/employees': () => json({ data: { employees: [], not_on_payroll: [] } }),
    });
    window.history.replaceState(null, '', '/payroll?run=r1');
    renderRoutes([at('/payroll', <PayrollPage />)], '/payroll?run=r1');
    expect(await screen.findByText(/Payslips were already emailed/)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Undo this pay run' })).not.toBeInTheDocument();
    window.history.replaceState(null, '', '/');
  });
});
