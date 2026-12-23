import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { balanceHint, daysText, type Balance, type LeaveType, type MyLeave } from '../../lib/leave';
import { LeavePage } from './LeavePage';
import { LeaveSettingsPage } from '../settings/LeaveSettingsPage';

afterEach(() => vi.unstubAllGlobals());

const me = {
  user: { id: 'u1', name: 'Thabo' },
  workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }] },
  memberships: [],
  permissions: {
    owner: false,
    group: [],
    companies: { c1: ['leave.settings.manage'] },
    guest_company_ids: [],
  },
};
const type = (
  kind: LeaveType['kind'],
  name: string,
  extra: Partial<LeaveType> = {},
): LeaveType => ({
  id: kind,
  kind,
  name,
  color: '#0f766e',
  paid: true,
  weeks_per_cycle: null,
  days_per_cycle: null,
  cycle_months: 12,
  accrual: 'upfront',
  carry_over: false,
  carry_max: null,
  carry_months: 6,
  note_after_days: null,
  min_service_months: null,
  counts: 'working',
  active: true,
  legal: true,
  rule: `${name} rule`,
  ...extra,
});
const annual: Balance = {
  type_id: 'annual',
  kind: 'annual',
  name: 'Annual leave',
  color: '#0f766e',
  paid: true,
  tracked: true,
  available: 13.75,
  entitlement: 15,
  earned: 13.75,
  carried: 2,
  carried_use_by: '2027-07-04',
  taken: 0,
  booked: 0,
  next_earning: { date: '2027-02-05', days: 1.25 },
  note: null,
};
const mine: MyLeave = {
  record: {
    id: 's1',
    company_id: 'c1',
    company: 'Ekasi',
    name: 'Thabo Khumalo',
    job_title: 'Technician',
    start_date: '2026-01-05',
    work_days: [1, 2, 3, 4, 5],
    is_me: true,
  },
  balances: [
    annual,
    {
      type_id: 'sick',
      kind: 'sick',
      name: 'Sick leave',
      color: '#b45309',
      paid: true,
      tracked: true,
      available: 30,
      entitlement: 30,
      taken: 0,
      note: null,
    },
    {
      type_id: 'parental',
      kind: 'parental',
      name: 'Parental leave',
      color: '#db2777',
      paid: false,
      tracked: false,
      taken: 0,
      note: 'Up to 4 months and 10 days around a birth or adoption, shared between the parents.',
    },
  ],
  types: [type('annual', 'Annual leave'), type('sick', 'Sick leave', { note_after_days: 2 })],
  holidays: [{ date: '2027-03-22', name: 'Human Rights Day (observed)', company: false }],
  can_manage: true,
};

describe('leave words', () => {
  it('says what comes next in plain words', () => {
    expect(daysText(1)).toBe('1 day');
    expect(daysText(13.75)).toBe('13.75 days');
    expect(balanceHint(annual)).toBe(
      '2 days from last year, use by Sun 4 Jul · +1.25 on Fri 5 Feb',
    );
  });
});

describe('my leave', () => {
  it('shows what I have left and works out how many days some dates would take', async () => {
    let asked: Record<string, unknown> = {};
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /leave/me': () => json({ data: mine }),
      'GET /leave/requests': () => json({ data: { can_manage: false, requests: [] } }),
      'GET /companies/c1/assignable': () => json({ data: [] }),
      'GET /leave/away': () => json({ data: {} }),
      'GET /leave/team': () =>
        json({
          data: {
            can_manage: false,
            types: mine.types,
            people: [{ ...mine.record, balances: mine.balances }],
          },
        }),
      'POST /leave/count': async (r) => {
        asked = (await r.json()) as Record<string, unknown>;
        return json({
          data: {
            days: 7,
            excluded: [{ date: '2026-12-25', reason: 'Public holiday: Christmas Day' }],
            after: 6.75,
            enough: true,
            note_needed: false,
            summary:
              'This takes 7 days of Annual leave. 25 Dec isn’t counted (public holiday). You’ll have 6.75 days left.',
          },
        });
      },
    });
    renderRoutes([at('/leave', <LeavePage />)], '/leave');
    const balances = await screen.findByRole('list', { name: 'My balances' });
    expect(within(balances).getByText('13.75')).toBeInTheDocument();
    expect(within(balances).getByText('When you need it')).toBeInTheDocument();
    expect(screen.queryByRole('tab')).toBeNull();
    await userEvent.type(screen.getByLabelText('First day'), '2026-12-21');
    await userEvent.type(screen.getByLabelText('Last day'), '2027-01-01');
    expect(await screen.findByText(/You’ll have 6.75 days left/)).toBeInTheDocument();
    expect(screen.getByText(/Public holiday: Christmas Day/)).toBeInTheDocument();
    expect(asked).toMatchObject({
      type_id: 'annual',
      from: '2026-12-21',
      to: '2027-01-01',
      start_half: false,
    });
    expect(screen.getByText('Human Rights Day (observed)')).toBeInTheDocument();
  });

  it('tells someone without a staff record what to do', async () => {
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /leave/me': () =>
        json({ data: { ...mine, record: null, balances: [], types: [], can_manage: false } }),
      'GET /leave/requests': () => json({ data: { can_manage: false, requests: [] } }),
      'GET /leave/team': () => json({ data: { can_manage: false, types: [], people: [] } }),
    });
    renderRoutes([at('/leave', <LeavePage />)], '/leave');
    expect(
      await screen.findByText(/Ask HR or the owner to add you on the Staff page/),
    ).toBeInTheDocument();
  });
});

describe('leave set-up', () => {
  it('changes the working week, shows BCEA types and the legal minimum, and adds a company day off', async () => {
    const calls: string[] = [];
    const settings = {
      company_id: 'c1',
      work_days: [1, 2, 3, 4, 5],
      max_away: null,
      types: [
        type('annual', 'Annual leave', { weeks_per_cycle: 3 }),
        type('custom', 'Study leave', { legal: false }),
      ],
      closed_days: [],
      holidays: [{ date: '2099-12-25', name: 'Christmas Day' }],
    };
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /leave/settings': () => json({ data: settings }),
      'PUT /leave/settings/work-days': async (r) => {
        calls.push(
          `days:${JSON.stringify(((await r.json()) as { work_days: number[] }).work_days)}`,
        );
        return json({ data: settings });
      },
      'PUT /leave/types/annual': () =>
        json(
          {
            type: 'validation',
            title: 'Some details need fixing',
            status: 422,
            detail: 'x',
            errors: {
              weeks_per_cycle: [
                'Annual leave can’t be less than 3 weeks a year (the BCEA minimum).',
              ],
            },
          },
          422,
        ),
      'PUT /leave/settings/max-away': async (r) => {
        calls.push(`max:${((await r.json()) as { max_away: number }).max_away}`);
        return json({ data: settings });
      },
      'POST /leave/closed-days': async (r) => {
        calls.push(`closed:${((await r.json()) as { name: string }).name}`);
        return json({ data: settings }, 201);
      },
    });
    renderRoutes([at('/settings/leave', <LeaveSettingsPage />)], '/settings/leave');
    await userEvent.click(await screen.findByRole('button', { name: 'Saturday' }));
    await waitFor(() => expect(calls).toContain('days:[1,2,3,4,5,6]'));
    await userEvent.type(screen.getByLabelText('Most people away at once'), '2');
    await userEvent.tab();
    await waitFor(() => expect(calls).toContain('max:2'));
    expect(screen.getAllByText('BCEA')).toHaveLength(1);
    await userEvent.click(screen.getAllByRole('button', { name: 'Change' })[0]!);
    const weeks = screen.getByLabelText('Weeks a year');
    await userEvent.clear(weeks);
    await userEvent.type(weeks, '2');
    await userEvent.click(screen.getByRole('button', { name: 'Save' }));
    expect(
      await screen.findByText('Annual leave can’t be less than 3 weeks a year (the BCEA minimum).'),
    ).toBeInTheDocument();
    await userEvent.type(screen.getByLabelText('Date'), '2027-12-24');
    await userEvent.type(screen.getByLabelText('What it is'), 'Office closed');
    await userEvent.click(screen.getByRole('button', { name: 'Add' }));
    await waitFor(() => expect(calls).toContain('closed:Office closed'));
    expect(screen.getByText('Christmas Day')).toBeInTheDocument();
  });
});
