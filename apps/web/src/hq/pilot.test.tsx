import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../test/render';
import { PilotPage } from './PilotPage';
import { CheckInsCard } from './CheckInsCard';

afterEach(() => vi.unstubAllGlobals());

const staff = {
  id: 'h1',
  name: 'Thabo',
  email: 't@uwh.example',
  role: 'support',
  abilities: ['customers.view', 'pilot.manage'],
};

describe('HQ pilot (Sprint 49B)', () => {
  it('shows each pilot customer at a glance and feedback waiting over a day first', async () => {
    mockApi({
      'GET /hq/me': () => json({ data: staff, two_factor_setup_required: false }),
      'GET /hq/pilot': () =>
        json({
          data: {
            summary: {
              customers: 1,
              live: 1,
              days_live_avg: 7,
              check_ins_due: 1,
              feedback_waiting: 1,
              red: 0,
            },
            customers: [
              {
                id: 'g1',
                name: 'Gatsheni Holdings',
                stage: 'live',
                cell: 'za-1',
                contact: 'Muzi',
                started_on: '2027-04-01',
                went_live_on: '2027-04-05',
                days_live: 7,
                health: [{ on: '2027-04-05', health: 'amber' }],
                last_check_in: '2027-04-05',
                next_check_in: '2027-04-12',
                check_in_due: true,
                open_actions: 2,
                feedback_open: 2,
                feedback_waiting: 1,
              },
            ],
            feedback: [
              {
                id: 'f1',
                kind: 'issue',
                title: 'Invoice PDF shows the wrong logo',
                status: 'new',
                workspace: 'Gatsheni Holdings',
                created_at: '2027-04-10T13:00:00Z',
                waiting: true,
              },
            ],
          },
        }),
    });
    renderRoutes([at('/pilot', <PilotPage />)], '/pilot');
    const card = within(await screen.findByRole('list', { name: 'Pilot customers' })).getByRole(
      'listitem',
    );
    expect(card).toHaveTextContent('Live 7 days');
    expect(card).toHaveTextContent('Feedback2 (1 late)');
    expect(
      within(card).getByLabelText('Health over the last check-ins: amber'),
    ).toBeInTheDocument();
    expect(screen.getByText('Feedback waiting over a day')).toBeInTheDocument();
    expect(screen.getByText(/answer today/)).toBeInTheDocument();
  });

  it('records a weekly check-in with health and an action', async () => {
    let saved = false;
    const calls = mockApi({
      'GET /hq/me': () => json({ data: staff, two_factor_setup_required: false }),
      'GET /hq/customers/g1/check-ins': () =>
        json({
          data: saved
            ? [
                {
                  id: 'c1',
                  held_on: '2027-04-12',
                  health: 'amber',
                  notes: 'Julocode still on WhatsApp groups.',
                  actions: [{ text: 'Connect WhatsApp', who: 'Thabo', due: null, done: false }],
                  recorded_by: 'Thabo',
                },
              ]
            : [],
        }),
      'POST /hq/customers/g1/check-ins': () => {
        saved = true;
        return json({ data: [] }, 201);
      },
    });
    const user = userEvent.setup();
    renderRoutes([at('/', <CheckInsCard groupId="g1" />)], '/');
    await user.click(await screen.findByRole('button', { name: /Record a check-in/ }));
    await user.click(screen.getByRole('button', { name: /Needs attention/ }));
    await user.type(screen.getByLabelText('Notes'), 'Julocode still on WhatsApp groups.');
    await user.click(screen.getByRole('button', { name: /Add an action/ }));
    await user.type(screen.getByLabelText('Action 1'), 'Connect WhatsApp');
    await user.type(screen.getByLabelText('Who for action 1'), 'Thabo');
    await user.click(screen.getByRole('button', { name: 'Save check-in' }));
    const post = calls.find((r) => r.method === 'POST');
    expect(await post!.clone().json()).toMatchObject({
      health: 'amber',
      notes: 'Julocode still on WhatsApp groups.',
      actions: [{ text: 'Connect WhatsApp', who: 'Thabo', due: null }],
    });
    expect(await screen.findByText('Connect WhatsApp')).toBeInTheDocument();
  });
});
