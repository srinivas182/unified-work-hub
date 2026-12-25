import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { hours, saIso, suggest, timeAt, type FieldBoard, type Visit } from '../../lib/field';
import { FieldBoardPage } from './FieldBoardPage';

afterEach(() => vi.unstubAllGlobals());

const me = {
  user: { id: 'u1', name: 'Muzi' },
  workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }] },
  memberships: [],
  permissions: {
    owner: false,
    group: [],
    companies: { c1: ['field.visit.dispatch'] },
    guest_company_ids: [],
  },
};
const visit = (over: Partial<Visit>): Visit => ({
  id: 'v1',
  company_id: 'c1',
  job: { id: 'j1', reference: 'EKA-42', title: 'Install Wi-Fi', status: 'Open' },
  technician_id: 'u2',
  technician: 'Sipho Mokoena',
  starts_at: '2027-02-01T07:00:00+00:00',
  ends_at: '2027-02-01T09:00:00+00:00',
  minutes: 120,
  address: '12 Main Rd, Midrand',
  area: 'Midrand',
  contact_name: null,
  contact_phone: null,
  notes: null,
  status: 'planned',
  on_way_at: null,
  arrived_at: null,
  finished_at: null,
  outcome: null,
  late: false,
  maps_url: null,
  ...over,
});

describe('timeline maths', () => {
  it('snaps a drop to 15 minutes on the 07:00 to 19:00 line', () => {
    expect(timeAt(0)).toBe('07:00');
    expect(timeAt(0.5)).toBe('13:00');
    expect(timeAt(0.26)).toBe('10:00');
    expect(saIso('2027-02-01', '10:45')).toBe('2027-02-01T10:45:00+02:00');
    expect(hours(90)).toBe('1h30');
  });
});

describe('find a time', () => {
  it('picks the earliest gap long enough, skipping people on leave', () => {
    const board = {
      date: '2027-02-01',
      technicians: [
        // Sipho: 09:00-11:00 and 10:30-12:00 booked: 30 minutes fits at 08:00, 90 only at 12:00.
        {
          id: 'u2',
          name: 'Sipho',
          away: false,
          booked_minutes: 210,
          warnings: [],
          visits: [
            visit({}),
            visit({ id: 'v2', starts_at: '2027-02-01T08:30:00+00:00', minutes: 90 }),
          ],
        },
        { id: 'u3', name: 'Nomsa', away: true, booked_minutes: 0, warnings: [], visits: [] },
        // Thabo: 08:00-11:00 booked, free from 11:00.
        {
          id: 'u4',
          name: 'Thabo',
          away: false,
          booked_minutes: 180,
          warnings: [],
          visits: [visit({ id: 'v3', starts_at: '2027-02-01T06:00:00+00:00', minutes: 180 })],
        },
      ],
      waiting: [],
      late: [],
      summary: { visits: 3, waiting: 0, late: 0, done: 0 },
    } satisfies FieldBoard;
    expect(suggest(board, 90)).toEqual({ technician_id: 'u4', name: 'Thabo', time: '11:00' });
    expect(suggest(board, 30)).toEqual({ technician_id: 'u2', name: 'Sipho', time: '08:00' });
    expect(suggest(board, 30, '13:05')).toEqual({
      technician_id: 'u4',
      name: 'Thabo',
      time: '13:15',
    });
  });
});

describe('the field dispatch board', () => {
  it('shows each technician’s day, warnings and what is still to plan, and plans a visit from a click', async () => {
    let patched: unknown;
    const board: FieldBoard = {
      date: '2027-02-01',
      technicians: [
        {
          id: 'u2',
          name: 'Sipho Mokoena',
          away: false,
          booked_minutes: 240,
          visits: [
            visit({}),
            visit({ id: 'v2', starts_at: '2027-02-01T08:00:00+00:00', minutes: 120 }),
          ],
          warnings: [
            {
              kind: 'overlap',
              text: 'Two visits at the same time: 10:00.',
              visit_ids: ['v1', 'v2'],
            },
          ],
        },
        { id: 'u3', name: 'Thabo Nkosi', away: true, booked_minutes: 0, visits: [], warnings: [] },
      ],
      waiting: [
        visit({
          id: 'v3',
          technician_id: null,
          technician: null,
          starts_at: null,
          ends_at: null,
          area: 'Soweto',
          job: { id: 'j3', reference: 'EKA-50', title: 'Fibre fault', status: 'Open' },
        }),
      ],
      late: [],
      summary: { visits: 2, waiting: 1, late: 0, done: 0 },
    };
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /field/board': () => json({ data: board }),
      'GET /companies/c1/assignable': () =>
        json({
          data: [
            { id: 'u2', name: 'Sipho Mokoena' },
            { id: 'u3', name: 'Thabo Nkosi' },
          ],
        }),
      'PATCH /visits/v3': async (r) => {
        patched = await r.json();
        return json({ data: {} });
      },
    });
    renderRoutes([at('/visits', <FieldBoardPage />)], '/visits');
    expect(await screen.findByText('Two visits at the same time: 10:00.')).toBeInTheDocument();
    expect(screen.getByText('On leave')).toBeInTheDocument();
    expect(screen.getByText('4h booked')).toBeInTheDocument();
    expect(screen.getByText(/1 still to plan/)).toBeInTheDocument();

    const tray = screen.getByRole('complementary', { name: 'Still to plan' });
    await userEvent.click(within(tray).getByRole('button', { name: /EKA-50/ }));
    await userEvent.selectOptions(screen.getByLabelText('Who goes'), 'u3');
    await userEvent.clear(screen.getByLabelText('Time'));
    await userEvent.type(screen.getByLabelText('Time'), '11:30');
    await userEvent.click(screen.getByRole('button', { name: 'Save' }));
    expect(patched).toMatchObject({ technician_id: 'u3', minutes: 120 });
    expect((patched as { starts_at: string }).starts_at).toMatch(/T11:30:00\+02:00$/);
  });
});
