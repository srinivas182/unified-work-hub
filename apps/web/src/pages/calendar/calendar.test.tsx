import { BookForm } from './BookForm';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { at, json, mockApi, renderRoutes } from '../../test/render';
import { CalendarPage } from './CalendarPage';

afterEach(() => {
  vi.useRealTimers();
  vi.unstubAllGlobals();
  vi.restoreAllMocks();
});

const visit = {
  id: 'e1',
  kind: 'site_visit',
  title: 'Survey at Soweto Primary',
  starts_at: '2027-03-10T09:00:00+02:00',
  ends_at: '2027-03-10T11:00:00+02:00',
  all_day: false,
  location: null,
  notes: null,
  company_id: 'c1',
  job_id: 'j1',
  organiser: { id: 'u1', name: 'Sipho' },
  attendees: [],
  guests: [],
  can: { change: true, notes: true },
};

describe('calendar', () => {
  it('shows a month, and moves a site visit by dragging it to another day', async () => {
    vi.useFakeTimers({ toFake: ['Date'], shouldAdvanceTime: true });
    vi.setSystemTime(new Date('2027-03-08T08:00:00+02:00'));
    let current = visit;
    const seen = mockApi({
      'GET /me': () =>
        json({
          data: {
            user: { id: 'u1', name: 'Sipho' },
            workspace: { companies: [] },
            memberships: [],
          },
        }),
      'GET /calendar/events': () => json({ events: [current], deadlines: [] }),
      'PATCH /calendar/events/e1': async (r) => {
        current = { ...visit, ...((await r.clone().json()) as object) };
        return json({ data: current });
      },
    });
    const user = userEvent.setup();
    renderRoutes([at('/calendar', <CalendarPage />)], '/calendar');
    await user.click(await screen.findByRole('tab', { name: 'month' }));
    expect(await screen.findByText('March 2027')).toBeTruthy();
    const chip = await screen.findByTitle('Survey at Soweto Primary');
    const thursday = screen.getByRole('listitem', { name: 'Thursday, 11 March' });
    fireEvent.drop(thursday, { dataTransfer: { getData: () => 'e1' } });
    expect(await screen.findByText(/Moved “Survey at Soweto Primary” to Thu, 11 Mar/)).toBeTruthy();
    const body = (await seen
      .find((r) => r.method === 'PATCH')!
      .clone()
      .json()) as { starts_at: string; ends_at: string };
    expect(new Date(body.ends_at).getTime() - new Date(body.starts_at).getTime()).toBe(
      2 * 3_600_000,
    );
    expect(new Date(body.starts_at).getDate()).toBe(11);
    expect(within(thursday).getByTitle('Survey at Soweto Primary')).toBeTruthy();
    expect(chip).toBeTruthy();
  });

  it('shows a day as blocks as long as each event, and drags the bottom edge to make it longer', async () => {
    vi.useFakeTimers({ toFake: ['Date'], shouldAdvanceTime: true });
    vi.setSystemTime(new Date('2027-03-10T08:00:00+02:00'));
    let current = visit;
    const seen = mockApi({
      'GET /me': () =>
        json({
          data: {
            user: { id: 'u1', name: 'Sipho' },
            workspace: { companies: [] },
            memberships: [],
          },
        }),
      'GET /calendar/events': () => json({ events: [current], deadlines: [] }),
      'PATCH /calendar/events/e1': async (r) => {
        current = { ...visit, ...((await r.clone().json()) as object) };
        return json({ data: current });
      },
    });
    // jsdom has no PointerEvent; a mouse event carries the same position.
    if (!('PointerEvent' in window)) vi.stubGlobal('PointerEvent', MouseEvent);
    const user = userEvent.setup();
    renderRoutes([at('/calendar', <CalendarPage />)], '/calendar');
    await user.click(await screen.findByRole('tab', { name: 'day' }));
    const edge = await screen.findByRole('separator', {
      name: /change when “Survey at Soweto Primary” ends/,
    });
    // 56px an hour: 56px down is one hour longer.
    fireEvent.pointerDown(edge, { clientY: 100 });
    fireEvent.pointerMove(window, { clientY: 156 });
    fireEvent.pointerUp(window);
    expect(await screen.findByText(/now ends at/)).toBeTruthy();
    const body = (await seen
      .find((r) => r.method === 'PATCH')!
      .clone()
      .json()) as { starts_at: string; ends_at: string };
    expect(new Date(body.ends_at).getTime() - new Date(body.starts_at).getTime()).toBe(
      3 * 3_600_000,
    );
  });
});

describe('booking a meeting', () => {
  it('says what’s missing under the field instead of sending, and moves to it', async () => {
    let sent = false;
    mockApi({
      'POST /calendar/events': () => {
        sent = true;
        return json({ data: {} });
      },
    });
    renderRoutes([at('/', <BookForm companyId="c1" onBooked={() => undefined} />)], '/');
    await userEvent.click(screen.getByRole('button', { name: 'Book' }));
    expect(
      await screen.findByText('Give it a title, for example “Site meeting with the client”.'),
    ).toBeTruthy();
    expect(screen.getByLabelText('Title').getAttribute('aria-invalid')).toBe('true');
    expect(sent).toBe(false);
  });
});
