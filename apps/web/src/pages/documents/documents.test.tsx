import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { startOfWeek } from '../../lib/calendar';
import { CalendarPage } from '../calendar/CalendarPage';
import { SignPage } from './SignPage';

afterEach(() => vi.unstubAllGlobals());

const token = 'a'.repeat(48);

describe('SignPage', () => {
  it('lets a signer get a code, sign and see the thank-you', async () => {
    const seen = mockApi({
      [`GET /sign/${token}`]: () =>
        json({
          data: {
            title: 'Service agreement – EKA-1',
            company: 'Ekasi iT Solutions',
            signer: { name: 'Thandi', email: 'thandi@client.co.za' },
            expires_at: new Date().toISOString(),
            notice: 'ECTA notice.',
          },
        }),
      [`POST /sign/${token}/code`]: () => new Response(null, { status: 204 }),
      [`POST /sign/${token}`]: () => json({ status: 'signed' }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/sign/:token', <SignPage />)], `/sign/${token}`);

    expect(
      await screen.findByRole('heading', { name: 'Service agreement – EKA-1' }),
    ).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Email me a code' }));
    expect(await screen.findByText(/Code sent/)).toBeInTheDocument();
    await user.type(screen.getByLabelText('Code from the email'), '123456');
    await user.click(screen.getByRole('checkbox'));
    await user.click(screen.getByRole('button', { name: 'Sign' }));
    expect(await screen.findByText(/it’s signed/)).toBeInTheDocument();
    const body = (await seen
      .find((r) => r.method === 'POST' && r.url.endsWith(`/sign/${token}`))!
      .clone()
      .json()) as Record<string, unknown>;
    expect(body).toMatchObject({
      code: '123456',
      typed_name: 'Thandi',
      agree: true,
      drawing: null,
    });
  });

  it('explains an expired or cancelled link', async () => {
    mockApi({
      [`GET /sign/${token}`]: () =>
        json(
          {
            type: 'about:blank',
            title: 'Link expired',
            status: 410,
            detail: 'This link has expired. Ask the sender to send it again.',
          },
          410,
        ),
    });
    renderRoutes([at('/sign/:token', <SignPage />)], `/sign/${token}`);
    expect(await screen.findByRole('alert')).toHaveTextContent('This link has expired');
  });
});

describe('CalendarPage', () => {
  it('shows the week with site visits and deadlines, and opens an entry with notes', async () => {
    const monday = startOfWeek(new Date());
    const visit = new Date(monday);
    visit.setHours(9);
    const seen = mockApi({
      'GET /me': () =>
        json({
          data: {
            user: {
              id: 'u1',
              name: 'T',
              email: null,
              phone: null,
              email_verified: true,
              two_factor_enabled: true,
            },
            workspace: { name: 'G', host: 'g', companies: [{ id: 'c1', name: 'Ekasi' }] },
            memberships: [],
            permissions: {
              owner: false,
              group: [],
              companies: { c1: ['calendar.event.view'] },
              guest_company_ids: [],
            },
          },
        }),
      'GET /companies/c1/assignable': () => json({ data: [] }),
      'GET /calendar/events': () =>
        json({
          events: [
            {
              id: 'e1',
              kind: 'site_visit',
              title: 'EKA-1: Server room',
              starts_at: visit.toISOString(),
              ends_at: new Date(visit.getTime() + 3600_000).toISOString(),
              all_day: false,
              location: 'Soweto',
              notes: null,
              company_id: 'c1',
              job_id: 'j1',
              organiser: { id: 'u1', name: 'T' },
              attendees: [],
              guests: [],
              can: { change: true, notes: true },
            },
          ],
          deadlines: [
            {
              id: 'j2',
              reference: 'EKA-2',
              title: 'Router',
              status_name: 'To do',
              due_at: visit.toISOString(),
              owner_id: 'u1',
            },
          ],
        }),
      'PUT /calendar/events/e1/notes': () => json({ data: {} }),
    });
    const user = userEvent.setup();
    renderRoutes([at('/calendar', <CalendarPage />)], '/calendar');

    await user.click(await screen.findByRole('button', { name: /EKA-1: Server room/ }));
    expect(screen.getByRole('link', { name: /Due .* EKA-2/ })).toHaveAttribute('href', '/jobs/j2');
    await user.type(screen.getByLabelText('Notes'), 'Bring ladder');
    await user.click(screen.getByRole('button', { name: 'Save notes' }));
    await waitFor(() => expect(seen.some((r) => r.method === 'PUT')).toBe(true));
  });
});
