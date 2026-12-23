import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { rangeLabel, type LeaveRequest, type MyLeave } from '../../lib/leave';
import { LeavePage } from './LeavePage';

afterEach(() => vi.unstubAllGlobals());

const me = {
  user: { id: 'u1', name: 'Thabo' },
  workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }] },
  memberships: [],
  permissions: { owner: false, group: [], companies: { c1: [] }, guest_company_ids: [] },
};
const annualType = {
  id: 'annual',
  kind: 'annual' as const,
  name: 'Annual leave',
  color: '#0f766e',
  paid: true,
  weeks_per_cycle: 3,
  days_per_cycle: null,
  cycle_months: 12,
  accrual: 'monthly' as const,
  carry_over: true,
  carry_max: null,
  carry_months: 6,
  note_after_days: null,
  min_service_months: null,
  counts: 'working' as const,
  active: true,
  legal: true,
  rule: 'rule',
};
const mine = {
  record: {
    id: 's1',
    company_id: 'c1',
    company: 'Ekasi',
    name: 'Thabo Khumalo',
    job_title: null,
    start_date: '2026-01-05',
    work_days: [1, 2, 3, 4, 5],
    is_me: true,
  },
  balances: [],
  types: [annualType],
  holidays: [],
  can_manage: false,
} as unknown as MyLeave;
const request = (extra: Partial<LeaveRequest> = {}): LeaveRequest => ({
  id: 'r1',
  company_id: 'c1',
  staff_record_id: 's2',
  person: 'Lerato Dube',
  is_me: false,
  type: { id: 'annual', name: 'Annual leave', color: '#0f766e', kind: 'annual' },
  from: '2027-01-11',
  to: '2027-01-15',
  start_half: false,
  end_half: false,
  days: 5,
  status: 'pending',
  reason: 'Family wedding',
  cover: { id: 'u3', name: 'Sipho' },
  hand_over: true,
  has_note: false,
  note_needed: false,
  approval_id: 'a1',
  decided_at: null,
  created_at: '2026-12-20T08:00:00Z',
  can_cancel: true,
  ...extra,
});

describe('leave dates', () => {
  it('reads a range in plain words', () => {
    expect(rangeLabel('2027-01-11', '2027-01-15')).toBe('Mon 11 Jan – Fri 15 Jan');
    expect(rangeLabel('2027-01-11', '2027-01-11')).toBe('Mon 11 Jan');
  });
});

describe('asking for leave', () => {
  it('asks with cover and hand-over, leaves away people out, and shows it waiting', async () => {
    let sent: Record<string, unknown> = {};
    let requests: LeaveRequest[] = [];
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /leave/me': () => json({ data: mine }),
      'GET /leave/team': () => json({ data: { can_manage: false, types: [], people: [] } }),
      'GET /leave/requests': () => json({ data: { can_manage: false, requests } }),
      'GET /companies/c1/assignable': () =>
        json({
          data: [
            { id: 'u3', name: 'Sipho' },
            { id: 'u4', name: 'Naledi' },
          ],
        }),
      'GET /leave/away': () => json({ data: { u4: { until: '2027-01-08', back: '2027-01-11' } } }),
      'POST /leave/count': () =>
        json({
          data: {
            days: 5,
            excluded: [],
            after: 8.75,
            enough: true,
            note_needed: false,
            summary: 'This takes 5 days of Annual leave.',
          },
        }),
      'POST /leave/requests': async (r) => {
        sent = (await r.json()) as Record<string, unknown>;
        requests = [request({ is_me: true, person: 'Thabo Khumalo', staff_record_id: 's1' })];
        return json({ data: requests[0] }, 201);
      },
    });
    renderRoutes([at('/leave', <LeavePage />)], '/leave');
    await userEvent.type(await screen.findByLabelText('First day'), '2027-01-11');
    await userEvent.type(screen.getByLabelText('Last day'), '2027-01-15');
    const cover = await screen.findByLabelText('Who covers (optional)');
    await waitFor(() => expect(within(cover).getByText('Sipho')).toBeInTheDocument());
    expect(within(cover).queryByText(/Naledi/)).toBeNull();
    await userEvent.selectOptions(cover, 'u3');
    await userEvent.type(
      screen.getByLabelText('Note for your manager (optional)'),
      'Family wedding',
    );
    await userEvent.click(screen.getByRole('button', { name: 'Ask for this leave' }));
    await waitFor(() =>
      expect(sent).toMatchObject({
        type_id: 'annual',
        from: '2027-01-11',
        to: '2027-01-15',
        cover_user_id: 'u3',
        hand_over: true,
        reason: 'Family wedding',
      }),
    );
    const list = await screen.findByRole('region', { name: 'My leave requests' });
    expect(within(list).getByText('Waiting for approval')).toBeInTheDocument();
    expect(within(list).getByText(/Sipho covers/)).toBeInTheDocument();
  });
});

describe('deciding leave', () => {
  it('shows who else is away, needs a reason to say no, and approves with one tap', async () => {
    const decisions: unknown[] = [];
    const month = new Date().toISOString().slice(0, 7);
    const team = {
      can_manage: true,
      requests: [
        request({
          clashes: {
            people: [{ name: 'Sipho', from: '2027-01-12', to: '2027-01-13' }],
            limit: 1,
            over_limit: true,
          },
        }),
      ],
    };
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /leave/me': () => json({ data: { ...mine, can_manage: true } }),
      'GET /leave/team': () =>
        json({
          data: {
            can_manage: true,
            types: [],
            people: [{ ...mine.record, id: 's2', name: 'Lerato Dube', is_me: false, balances: [] }],
          },
        }),
      'GET /leave/requests': (r) =>
        json({
          data:
            new URL(r.url).searchParams.get('scope') === 'team'
              ? team
              : { can_manage: true, requests: [] },
        }),
      'GET /companies/c1/assignable': () => json({ data: [] }),
      'GET /leave/away': () => json({ data: {} }),
      'GET /leave/month': () =>
        json({
          data: {
            month,
            work_days: [1, 2, 3, 4, 5],
            people: [{ id: 's2', name: 'Lerato Dube', is_me: false }],
            entries: [
              {
                id: 'r1',
                staff_record_id: 's2',
                from: `${month}-10`,
                to: `${month}-12`,
                status: 'pending',
                type: 'Annual leave',
                color: '#0f766e',
              },
            ],
            days_off: [{ date: '2027-01-01', name: 'New Year’s Day' }],
          },
        }),
      'POST /approvals/a1/decide': async (r) => {
        decisions.push(await r.json());
        return json({ data: {} });
      },
    });
    renderRoutes([at('/leave', <LeavePage />)], '/leave');
    await userEvent.click(await screen.findByRole('tab', { name: /Everyone.*1 waiting/ }));
    const waiting = await screen.findByRole('region', { name: 'Waiting for a decision' });
    expect(within(waiting).getByText(/Also away: Sipho/)).toBeInTheDocument();
    expect(within(waiting).getByText(/More than the 1 allowed away at once/)).toBeInTheDocument();
    await userEvent.click(within(waiting).getByRole('button', { name: 'Not approved' }));
    expect(within(waiting).getByRole('button', { name: 'Send' })).toBeDisabled();
    await userEvent.click(within(waiting).getByRole('button', { name: 'Approve' }));
    await waitFor(() => expect(decisions).toEqual([{ decision: 'approve', comment: null }]));
    expect(await screen.findByRole('region', { name: 'Who’s away' })).toBeInTheDocument();
    expect(screen.getAllByTitle('Annual leave (waiting)')).toHaveLength(3);
  });
});
