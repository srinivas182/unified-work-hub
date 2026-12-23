import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { DeskPage } from './DeskPage';
import { TicketPanel } from './TicketPanel';
import { clockText, type DeskBoard, type TicketCard } from '../../lib/desk';

afterEach(() => vi.unstubAllGlobals());

const me = {
  user: { id: 'u1', name: 'Lerato' },
  workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }] },
  memberships: [],
  permissions: {
    owner: false,
    group: [],
    companies: { c1: ['work.job.view', 'work.job.create'] },
    guest_company_ids: [],
  },
};

const card = (over: Partial<TicketCard> = {}): TicketCard => ({
  id: 't1',
  reference: 'EKA-60',
  title: 'Printer keeps jamming',
  status: 'new',
  open: true,
  priority: 'urgent',
  owner: null,
  client: 'Orlando Clinic',
  requester: 'Thandi',
  channel: 'phone',
  work_job_id: null,
  clocks: [
    {
      kind: 'respond',
      target_minutes: 60,
      used_minutes: 75,
      due_at: null,
      paused: false,
      stage: 'over',
      stopped_at: null,
    },
    {
      kind: 'resolve',
      target_minutes: 240,
      used_minutes: 75,
      due_at: null,
      paused: false,
      stage: 'on_track',
      stopped_at: null,
    },
  ],
  stage: 'over',
  created_at: '2027-03-01T06:00:00Z',
  ...over,
});

const board = (over: Partial<DeskBoard> = {}): DeskBoard => ({
  company_id: 'c1',
  enabled: true,
  can_setup: false,
  can_create: true,
  defaults: { urgent: [60, 240] },
  columns: [
    { key: 'new', name: 'New', category: 'open', paused: false, tickets: [card()] },
    { key: 'open', name: 'Working on it', category: 'active', paused: false, tickets: [] },
    {
      key: 'waiting',
      name: 'Waiting on the client',
      category: 'active',
      paused: true,
      tickets: [],
    },
  ],
  counts: { open: 1, late: 1, at_risk: 0, unassigned: 1 },
  ...over,
});

describe('countdowns', () => {
  it('says how long is left, how late, or paused', () => {
    const base = card().clocks[1]!;
    expect(
      clockText({ ...base, due_at: '2027-03-01T10:00:00Z' }, Date.parse('2027-03-01T08:30:00Z'))
        .text,
    ).toBe('Fix in 1 h 30 min');
    expect(
      clockText(
        { ...base, due_at: '2027-03-01T08:00:00Z', stage: 'over' },
        Date.parse('2027-03-01T09:00:00Z'),
      ),
    ).toEqual({ text: 'Fix: 1 h over', tone: 'late' });
    expect(clockText({ ...base, paused: true }).text).toBe('Fix: paused');
  });
});

describe('service desk board', () => {
  it('shows tickets with countdowns and moves one with the keyboard menu', async () => {
    let body: unknown;
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /desk/board': () => json({ data: board() }),
      'PATCH /jobs/t1': async (r) => {
        body = await r.json();
        return json({ data: {} });
      },
    });
    renderRoutes([at('/desk', <DeskPage />)], '/desk');
    expect(await screen.findByText('Printer keeps jamming')).toBeInTheDocument();
    expect(screen.getByText(/1 past their time target/)).toBeInTheDocument();
    expect(screen.getByText(/Reply: 15 min over/)).toBeInTheDocument();
    expect(screen.getByText('Orlando Clinic · Thandi')).toBeInTheDocument();
    await userEvent.selectOptions(screen.getByLabelText('Move EKA-60'), 'open');
    await waitFor(() => expect(body).toEqual({ status: 'open' }));
  });

  it('offers to turn the desk on with the starting time targets', async () => {
    let setup = false;
    mockApi({
      'GET /me': () => json({ data: me }),
      'GET /desk/board': () =>
        json({ data: board({ enabled: false, can_setup: true, columns: [] }) }),
      'POST /desk/setup': () => {
        setup = true;
        return json({ data: board() });
      },
    });
    renderRoutes([at('/desk', <DeskPage />)], '/desk');
    expect(
      await screen.findByText('Time targets you start with (working hours; change them any time)'),
    ).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Turn on the service desk' }));
    await waitFor(() => expect(setup).toBe(true));
    expect(await screen.findByText('Printer keeps jamming')).toBeInTheDocument();
  });
});

describe('ticket panel', () => {
  it('makes a job from the ticket and says the ticket follows it', async () => {
    let body: unknown;
    const detail = {
      job_id: 't1',
      ticket: {
        channel: 'phone',
        requester: { name: 'Thandi', email: 'thandi@clinic.example', phone: null },
        work_job: null,
        clocks: [],
        can_make_job: true,
      },
    };
    mockApi({
      'GET /desk/tickets/t1': () => json({ data: detail }),
      'POST /desk/tickets/t1/job': async (r) => {
        body = await r.json();
        return json(
          {
            data: {
              ...detail,
              ticket: {
                ...detail.ticket,
                can_make_job: false,
                work_job: {
                  id: 'j9',
                  reference: 'EKA-61',
                  title: 'On-site visit',
                  status_name: 'To do',
                  open: true,
                },
              },
            },
          },
          201,
        );
      },
    });
    renderRoutes([at('/jobs/:id', <TicketPanel jobId="t1" />)], '/jobs/t1');
    expect(await screen.findByText(/Phone call from Thandi/)).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: /make it a job/ }));
    await userEvent.type(screen.getByLabelText('Job title'), 'On-site visit');
    await userEvent.click(screen.getByRole('button', { name: 'Make the job' }));
    await waitFor(() => expect(body).toEqual({ title: 'On-site visit' }));
    expect(await screen.findByText(/marked fixed when the job is done/)).toBeInTheDocument();
  });
});
