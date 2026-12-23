import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { TimePage } from './TimePage';
import type { Running, TeamWeek, Week } from '../../lib/time';

afterEach(() => vi.unstubAllGlobals());

const me = (perms: string[]) => ({
  user: { id: 'u1', name: 'Thabo' },
  workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Ekasi iT Solutions' }] },
  memberships: [],
  permissions: { owner: false, group: [], companies: { c1: perms }, guest_company_ids: [] },
});

const job = { id: 'j1', reference: 'EKA-44', title: 'Campus Wi-Fi', client: true, open: true };

const week = (over: Partial<Week> = {}): Week => ({
  company_id: 'c1',
  week_start: '2027-01-11',
  today: '2027-01-13',
  sheet: { status: 'open', submitted_at: null, decided_at: null, approval_request_id: null },
  rows: [
    {
      job,
      billable: true,
      days: [90, 0, 0, 0, 0, 0, 0],
      total: 90,
      notes: ['Patch panel'],
      entries: [],
    },
  ],
  totals: [90, 0, 0, 0, 0, 0, 0],
  total: 90,
  suggested: [],
  running: null,
  locked: false,
  ...over,
});

describe('timesheet', () => {
  it('reads what you type in a cell, saves the minutes, and explains what it can’t read', async () => {
    const bodies: unknown[] = [];
    mockApi({
      'GET /me': () => json({ data: me(['time.entry.log']) }),
      'GET /time/week': () => json({ data: week() }),
      'PUT /time/week/cell': async (r) => {
        bodies.push(await r.json());
        return json({
          data: week({
            rows: [{ ...week().rows[0]!, days: [90, 150, 0, 0, 0, 0, 0], total: 240 }],
            totals: [90, 150, 0, 0, 0, 0, 0],
            total: 240,
          }),
        });
      },
    });
    renderRoutes([at('/time', <TimePage />)], '/time');
    const tue = await screen.findByRole('textbox', { name: /EKA-44, Tuesday,? 12 January/ });
    await userEvent.type(tue, '2.5{Enter}');
    await waitFor(() =>
      expect(bodies).toEqual([
        { company_id: 'c1', date: '2027-01-12', job_id: 'j1', minutes: 150 },
      ]),
    );
    expect(await screen.findByText('4h')).toBeInTheDocument();

    const wed = screen.getByRole('textbox', { name: /EKA-44, Wednesday,? 13 January/ });
    await userEvent.type(wed, 'lunch{Enter}');
    expect(await screen.findByRole('alert')).toHaveTextContent('“lunch” isn’t a time we can read');
    expect(bodies).toHaveLength(1);
    expect(screen.getByRole('textbox', { name: /EKA-44, Thursday,? 14 January/ })).toBeDisabled();
  });

  it('sends the week for approval and locks the grid', async () => {
    mockApi({
      'GET /me': () => json({ data: me(['time.entry.log']) }),
      'GET /time/week': () => json({ data: week() }),
      'POST /time/week/submit': () =>
        json({
          data: week({
            locked: true,
            sheet: {
              status: 'submitted',
              submitted_at: '2027-01-15T15:00:00Z',
              decided_at: null,
              approval_request_id: 'a1',
            },
          }),
        }),
    });
    renderRoutes([at('/time', <TimePage />)], '/time');
    await userEvent.click(await screen.findByRole('button', { name: /Send for approval/ }));
    expect(await screen.findByText('Waiting for approval')).toBeInTheDocument();
    expect(screen.getByRole('textbox', { name: /EKA-44, Monday,? 11 January/ })).toBeDisabled();
    expect(screen.queryByRole('button', { name: /Send for approval/ })).not.toBeInTheDocument();
  });

  it('asks when you stopped a forgotten timer before stopping it', async () => {
    let body: Record<string, unknown> | undefined;
    const running: Running = {
      id: 't1',
      company_id: 'c1',
      job,
      started_at: '2027-01-12T05:00:00Z',
      elapsed_minutes: 1740,
      long: true,
      note: null,
      billable: true,
    };
    mockApi({
      'GET /me': () => json({ data: me(['time.entry.log']) }),
      'GET /time/week': () => json({ data: week({ running: body ? null : running }) }),
      'POST /time/timer/stop': async (r) => {
        body = (await r.json()) as Record<string, unknown>;
        return json({ data: { id: 't1', minutes: 600, running: false } });
      },
      'GET /time/timer': () => json({ data: null }),
    });
    renderRoutes([at('/time', <TimePage />)], '/time');
    expect(await screen.findByText(/Still going\? When did you stop\?/)).toBeInTheDocument();
    const stop = screen.getByRole('button', { name: /Stop/ });
    expect(stop).toBeDisabled();
    await userEvent.type(screen.getByLabelText(/When did you stop/), '17:00');
    await userEvent.click(stop);
    await waitFor(() => expect(body).toEqual({ ended_at: '2027-01-12T15:00:00.000Z' }));
    expect(await screen.findByText('Saved 10h on EKA-44.')).toBeInTheDocument();
  });

  it('shows the team’s week to supervisors and reminds the ones who haven’t sent', async () => {
    let reminded: unknown;
    const team: TeamWeek = {
      company_id: 'c1',
      week_start: '2027-01-04',
      today: '2027-01-13',
      people: [
        {
          user: { id: 'u2', name: 'Ayanda K.' },
          days: [480, 480, 0, 0, 0, 0, 0],
          total: 960,
          billable: 600,
          status: 'submitted',
          approval_request_id: 'a2',
        },
        {
          user: { id: 'u3', name: 'Sipho Dube' },
          days: [0, 0, 0, 0, 0, 0, 0],
          total: 0,
          billable: 0,
          status: 'open',
          approval_request_id: null,
        },
      ],
    };
    mockApi({
      'GET /me': () => json({ data: me(['time.entry.log', 'time.team.view']) }),
      'GET /time/week': () => json({ data: week({ week_start: '2027-01-04' }) }),
      'GET /time/team': () => json({ data: team }),
      'POST /time/team/remind': async (r) => {
        reminded = await r.json();
        return json({ data: { reminded: 1 } });
      },
    });
    renderRoutes([at('/time', <TimePage />)], '/time?week=2027-01-04&view=team');
    expect(await screen.findByText('Nothing logged')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Waiting for approval' })).toHaveAttribute(
      'href',
      '/approvals/a2',
    );
    await userEvent.click(screen.getByRole('button', { name: /Remind the 1 who haven’t sent/ }));
    await waitFor(() =>
      expect(reminded).toEqual({ company_id: 'c1', week: '2027-01-04', user_ids: ['u3'] }),
    );
    expect(await screen.findByText(/Reminded 1 person/)).toBeInTheDocument();
  });
});
